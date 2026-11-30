<?php

use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionCommand;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionHandler;
use AulaX\Attendance\Application\Sheet\LoadAttendanceSheetQuery;
use AulaX\Attendance\Application\Summary\ListAttendanceAlertsQuery;
use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-NF01, ASI-NF02:
 *  - Load + record roll call for 40 students in < 500 ms with constant query count (no N+1).
 *  - Risk alerts board for 40 students × 60 sessions (2,400 records) in < 500 ms.
 */
test('meets roll-call and risk-alerts latency and query-count budgets', function () {
    Carbon::setTestNow('2026-12-10 09:00:00');
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);
    $institution = tenant([
        'subdomain' => 'asi-perf',
        'name' => 'Colegio Rendimiento',
        'education_levels' => ['media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $this->actingAs($director);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 40,
    ]);
    $subjectId = (int) DB::table('subjects')->where('education_level', 'media_general')->value('id');
    DB::table('curriculum_subjects')->insert([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'subject_id' => $subjectId,
    ]);

    $studentIds = [];
    $entries = [];

    for ($i = 1; $i <= 40; $i++) {
        $sid = DB::table('students')->insertGetId([
            'given_names' => "Estudiante {$i}",
            'family_names' => sprintf('Apellido %02d', $i),
            'sex' => $i % 2 === 0 ? 'female' : 'male',
            'birth_date' => '2014-05-10',
            'nationality' => 'V',
            'identification_type' => 'national_id',
            'identification' => sprintf('V38%06d', $i),
            'status' => 'active',
        ]);
        DB::table('enrollments')->insert([
            'student_id' => $sid,
            'school_year_id' => $yearId,
            'section_id' => $sectionId,
            'grade' => 'media_1',
            'starts_on' => '2026-09-16',
            'registered_at' => '2026-09-16 08:00:00',
            'registered_by' => $director->id,
        ]);
        $studentIds[] = $sid;
        $entries[] = ['studentId' => $sid, 'status' => $i <= 5 ? 'absent' : 'present', 'note' => null];
    }

    /** @var LoadAttendanceSheetQuery $loadSheet */
    $loadSheet = app(LoadAttendanceSheetQuery::class);
    /** @var RecordAttendanceSessionHandler $recordHandler */
    $recordHandler = app(RecordAttendanceSessionHandler::class);
    /** @var ListAttendanceAlertsQuery $alertsQuery */
    $alertsQuery = app(ListAttendanceAlertsQuery::class);

    // 1. ASI-NF01: load sheet + save 40-student session < 500 ms each & constant SQL query count (no N+1).
    DB::flushQueryLog();
    DB::enableQueryLog();
    $startLoad = hrtime(true);
    $sheet = $loadSheet($yearId, $sectionId, '2026-12-09', $subjectId);
    $loadMs = (hrtime(true) - $startLoad) / 1_000_000;
    $loadQueries = count(DB::getQueryLog());

    DB::flushQueryLog();
    $startSave = hrtime(true);
    $recordHandler(new RecordAttendanceSessionCommand($yearId, $sectionId, $subjectId, '2026-12-09', $entries));
    $saveMs = (hrtime(true) - $startSave) / 1_000_000;
    $saveQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect($sheet->rows)->toHaveCount(40)
        ->and($loadMs)->toBeLessThan(500.0)
        ->and($saveMs)->toBeLessThan(500.0)
        ->and($loadQueries)->toBeLessThan(30)
        ->and($saveQueries)->toBeLessThan(30);

    // 2. Seed 59 more sessions (total 60 sessions × 40 students = 2,400 records) via direct bulk insert.
    $baseDate = new DateTimeImmutable('2026-09-17');
    $nowTs = now()->toDateTimeString();

    for ($day = 0; $day < 59; $day++) {
        $sessionId = DB::table('attendance_sessions')->insertGetId([
            'school_year_id' => $yearId,
            'term' => 1,
            'section_id' => $sectionId,
            'subject_id' => $subjectId,
            'occurred_on' => $baseDate->modify("+{$day} days")->format('Y-m-d'),
            'recorded_by' => $director->id,
            'updated_by' => $director->id,
            'created_at' => $nowTs,
            'updated_at' => $nowTs,
        ]);

        $batch = [];
        foreach ($studentIds as $idx => $sid) {
            $batch[] = [
                'attendance_session_id' => $sessionId,
                'student_id' => $sid,
                'status' => ($idx < 5 && $day < 20) ? 'absent' : 'present',
                'note' => null,
                'created_at' => $nowTs,
                'updated_at' => $nowTs,
            ];
        }
        DB::table('attendance_records')->insert($batch);
    }

    // ASI-NF02: alerts board over 40 × 60 records < 500 ms.
    $startAlerts = hrtime(true);
    $board = $alertsQuery($yearId, 1, null, $sectionId, false);
    $alertsMs = (hrtime(true) - $startAlerts) / 1_000_000;

    expect($board->totalStudents)->toBe(40)
        ->and($board->atRiskCount)->toBe(5)
        ->and($alertsMs)->toBeLessThan(500.0);

    Carbon::setTestNow();
})->group('perf');
