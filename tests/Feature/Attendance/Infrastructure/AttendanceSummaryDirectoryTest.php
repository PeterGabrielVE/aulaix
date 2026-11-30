<?php

use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Domain\AttendanceMode;
use AulaX\Attendance\Domain\AttendanceSession;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Domain\AttendanceStatus;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R02.6, R05.1, R05.2, R05.4, ADR 0016: SQL COUNT(*) FILTER
 * aggregation by term, year, subject and across section moves.
 */
test('aggregates attendance summaries by term, year, subject and section across section moves', function () {
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant(['subdomain' => 'asi-summary-dir', 'name' => 'Colegio Resumen']);
    $actor = userWithRole($institution, 'Administrador');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $sectionA = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 35,
    ]);
    $sectionB = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'B',
        'capacity' => 35,
    ]);

    $subjects = DB::table('subjects')->where('education_level', 'media_general')->limit(2)->pluck('id')->all();
    [$mathId, $historyId] = [(int) $subjects[0], (int) $subjects[1]];

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Sofía',
        'family_names' => 'Mendoza',
        'sex' => 'female',
        'birth_date' => '2014-02-20',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V32000111',
        'status' => 'active',
    ]);

    /** @var AttendanceSessionRepository $repo */
    $repo = app(AttendanceSessionRepository::class);
    /** @var AttendanceSummaryDirectory $directory */
    $directory = app(AttendanceSummaryDirectory::class);
    $now = new DateTimeImmutable('2026-10-20 09:00:00');

    // Term 1 in section A: Math -> Present, Absent; History -> Late.
    $repo->save(AttendanceSession::record(
        $yearId, 1, $sectionA, AttendanceMode::BySubject, $mathId, new DateTimeImmutable('2026-10-05'),
        [['studentId' => $studentId, 'status' => AttendanceStatus::Present, 'note' => null]],
        $actor->id, $now,
    ));
    $repo->save(AttendanceSession::record(
        $yearId, 1, $sectionA, AttendanceMode::BySubject, $mathId, new DateTimeImmutable('2026-10-06'),
        [['studentId' => $studentId, 'status' => AttendanceStatus::Absent, 'note' => null]],
        $actor->id, $now,
    ));
    $repo->save(AttendanceSession::record(
        $yearId, 1, $sectionA, AttendanceMode::BySubject, $historyId, new DateTimeImmutable('2026-10-07'),
        [['studentId' => $studentId, 'status' => AttendanceStatus::Late, 'note' => null]],
        $actor->id, $now,
    ));

    // Student moves to section B in Term 1: Math -> Justified; Term 2: History -> Absent.
    $repo->save(AttendanceSession::record(
        $yearId, 1, $sectionB, AttendanceMode::BySubject, $mathId, new DateTimeImmutable('2026-10-12'),
        [['studentId' => $studentId, 'status' => AttendanceStatus::Justified, 'note' => 'Reposo']],
        $actor->id, $now,
    ));
    $repo->save(AttendanceSession::record(
        $yearId, 2, $sectionB, AttendanceMode::BySubject, $historyId, new DateTimeImmutable('2027-01-20'),
        [['studentId' => $studentId, 'status' => AttendanceStatus::Absent, 'note' => null]],
        $actor->id, $now,
    ));

    // Term summaries aggregate across section A + section B seamlessly.
    $byTerm = $directory->summariesByTermForStudents($yearId, [$studentId]);
    expect($byTerm[$studentId][1]->totalSessions)->toBe(4)
        ->and($byTerm[$studentId][1]->present)->toBe(1)
        ->and($byTerm[$studentId][1]->late)->toBe(1)
        ->and($byTerm[$studentId][1]->unjustifiedAbsences)->toBe(1)
        ->and($byTerm[$studentId][1]->justifiedAbsences)->toBe(1)
        ->and($byTerm[$studentId][1]->effectivePercentage())->toBe(75.0)
        ->and($byTerm[$studentId][1]->isAtRisk())->toBeFalse()
        ->and($byTerm[$studentId][2]->totalSessions)->toBe(1)
        ->and($byTerm[$studentId][2]->unjustifiedAbsences)->toBe(1)
        ->and($byTerm[$studentId][2]->effectivePercentage())->toBe(0.0)
        ->and($byTerm[$studentId][2]->isAtRisk())->toBeTrue();

    // Subject summaries detect risk in History (1 Late + 1 Absent = 50.0 %) while Math is 66.7 % (2/3).
    $bySubject = $directory->summariesBySubjectForStudents($yearId, [$studentId]);
    expect($bySubject[$studentId][$mathId]->totalSessions)->toBe(3)
        ->and($bySubject[$studentId][$mathId]->effectivePercentage())->toBe(66.7)
        ->and($bySubject[$studentId][$mathId]->isAtRisk())->toBeTrue()
        ->and($bySubject[$studentId][$historyId]->totalSessions)->toBe(2)
        ->and($bySubject[$studentId][$historyId]->effectivePercentage())->toBe(50.0)
        ->and($bySubject[$studentId][$historyId]->isAtRisk())->toBeTrue();

    // Chronological records newest first.
    $records = $directory->recordsForStudent($yearId, $studentId);
    expect($records)->toHaveCount(5)
        ->and($records[0]['occurredOn'])->toBe('2027-01-20')
        ->and($records[4]['occurredOn'])->toBe('2026-10-05');
});
