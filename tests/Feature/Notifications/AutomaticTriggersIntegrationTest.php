<?php

use AulaX\AcademicCalendar\Application\CloseTerm\CloseTermHandler;
use AulaX\AcademicCalendar\Application\ReopenTerm\ReopenTermHandler;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionCommand;
use AulaX\Attendance\Application\RecordSession\RecordAttendanceSessionHandler;
use AulaX\Catalogs\Application\Subjects;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportCommand;
use AulaX\Documents\Application\IssueTermReport\IssueTermReportHandler;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Infrastructure\Mail\DeliverNotificationEmailJob;
use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;

/**
 * SPEC-019 NOT-R02.4, NOT-R03.1 – R03.5, ADR 0012 / ADR 0017:
 * real end-to-end execution of AcademicCalendar, Attendance and Documents
 * handlers triggers Notifications hooks through Laravel container tags,
 * persisting internal notifications and queueing tenant-scoped emails.
 */
test('dispatches notifications end-to-end when closing terms, recording risky attendance and issuing report cards', function () {
    Carbon::setTestNow('2027-01-20 09:00:00');
    Storage::fake(config('tenancy.files_disk'));
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'not-hooks-e2e',
        'name' => 'Colegio Disparadores',
        'dea_code' => 'S9090D',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $coordinator = userWithRole($institution, 'Coordinador');
    $teacher = userWithRole($institution, 'Docente');
    $guardianUser = userWithRole($institution, 'Representante');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'pending'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $subjectId = app(Subjects::class)->ofLevel('media_general')[0]['id'];
    DB::table('curriculum_subjects')->insert([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'subject_id' => $subjectId,
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $primarySectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Camila',
        'family_names' => 'Mendoza',
        'sex' => 'female',
        'birth_date' => '2013-03-15',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V37111222',
        'status' => 'active',
        'allergies' => 'Dato médico privado',
    ]);
    $primaryStudentId = DB::table('students')->insertGetId([
        'given_names' => 'Tomás',
        'family_names' => 'Rivas',
        'sex' => 'male',
        'birth_date' => '2018-04-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V37111333',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        [
            'student_id' => $studentId,
            'school_year_id' => $yearId,
            'section_id' => $sectionId,
            'grade' => 'media_1',
            'starts_on' => '2026-09-16',
            'registered_by' => $director->id,
            'registered_at' => now(),
        ],
        [
            'student_id' => $primaryStudentId,
            'school_year_id' => $yearId,
            'section_id' => $primarySectionId,
            'grade' => 'primaria_3',
            'starts_on' => '2026-09-16',
            'registered_by' => $director->id,
            'registered_at' => now(),
        ],
    ]);

    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Laura',
        'family_names' => 'Mendoza',
        'document_type' => 'national_id',
        'document' => 'V15111222',
        'phone' => '04141234567',
        'email' => $guardianUser->email,
        'account_id' => $guardianUser->id,
    ]);
    DB::table('guardianships')->insert([
        ['student_id' => $studentId, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
        ['student_id' => $primaryStudentId, 'guardian_id' => $guardianId, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
    ]);

    // Grade in term 1 so report card can be issued after term 1 closes.
    $planId = DB::table('evaluation_plans')->insertGetId([
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'subject_id' => $subjectId,
        'term' => 1,
    ]);
    $activityId = DB::table('evaluation_activities')->insertGetId([
        'plan_id' => $planId,
        'name' => 'Prueba 1',
        'date' => '2026-10-15',
        'weight' => 10000,
        'position' => 1,
    ]);
    DB::table('activity_grades')->insert([
        'activity_id' => $activityId,
        'student_id' => $studentId,
        'score' => 1700,
        'not_presented' => false,
    ]);

    $this->actingAs($director);
    Queue::fake();

    // 1. Closing term 1 notifies Teacher and Coordinator (NOT-R03.1).
    app(CloseTermHandler::class)($yearId, confirmed: true, exceptionJustification: 'Cierre de prueba');

    $calendarNotifs = DB::table('notifications')
        ->where('category', NotificationCategory::Calendar->value)
        ->pluck('recipient_account_id')
        ->all();
    sort($calendarNotifs);
    $expectedStaff = [$coordinator->id, $teacher->id];
    sort($expectedStaff);
    expect($calendarNotifs)->toBe($expectedStaff);
    Queue::assertPushed(DeliverNotificationEmailJob::class, 2);

    // Reopening and closing again triggers reopen notification as well.
    app(ReopenTermHandler::class)($yearId, 1, 'Corrección breve');
    expect(DB::table('notifications')->where('category', NotificationCategory::Calendar->value)->count())->toBe(4);
    app(CloseTermHandler::class)($yearId, confirmed: true, exceptionJustification: 'Cierre definitivo');

    // 2. Recording an unjustified absence for primaryStudentId in open term 2 puts attendance at 0% (< 75%) => alerts coordinator + guardian with 7-day cooldown (NOT-R03.2, R03.3).
    Queue::fake();
    app(RecordAttendanceSessionHandler::class)(new RecordAttendanceSessionCommand(
        schoolYearId: $yearId,
        sectionId: $primarySectionId,
        subjectId: null,
        occurredOn: '2027-01-12',
        entries: [['studentId' => $primaryStudentId, 'status' => 'absent', 'note' => null]],
    ));

    $riskNotifs = DB::table('notifications')
        ->where('category', NotificationCategory::Attendance->value)
        ->get();
    expect($riskNotifs->pluck('recipient_account_id')->all())->toContain($guardianUser->id, $coordinator->id);
    $initialRiskCount = $riskNotifs->count();

    // Recording another absence 2 days later stays within 7-day cooldown => zero new risk notifications.
    app(RecordAttendanceSessionHandler::class)(new RecordAttendanceSessionCommand(
        schoolYearId: $yearId,
        sectionId: $primarySectionId,
        subjectId: null,
        occurredOn: '2027-01-14',
        entries: [['studentId' => $primaryStudentId, 'status' => 'absent', 'note' => null]],
    ));
    expect(DB::table('notifications')->where('category', NotificationCategory::Attendance->value)->count())
        ->toBe($initialRiskCount);

    // 3. Issuing term 1 report card notifies guardian without PDF bytes or detailed grade score (NOT-R02.4, R03.4).
    Queue::fake();
    app(IssueTermReportHandler::class)(new IssueTermReportCommand(
        studentId: $studentId,
        schoolYearId: $yearId,
        sectionId: $sectionId,
        term: 1,
    ));

    $reportNotif = DB::table('notifications')
        ->where('category', NotificationCategory::ReportCard->value)
        ->where('recipient_account_id', $guardianUser->id)
        ->first();
    expect($reportNotif)->not->toBeNull()
        ->and($reportNotif->title)->toContain('Boleta disponible')
        ->and($reportNotif->body)->not->toContain('17,00')
        ->and($reportNotif->body)->not->toContain('Dato médico');

    Queue::assertPushed(DeliverNotificationEmailJob::class, function (DeliverNotificationEmailJob $job) use ($guardianUser, $institution): bool {
        return $job->institutionId() === $institution->id
            && $job->recipientEmail === $guardianUser->email
            && $job->category === NotificationCategory::ReportCard->value
            && ! str_contains($job->bodyText, '17');
    });
});
