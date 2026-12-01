<?php

use AulaX\Notifications\Application\Port\InboxDirectory;
use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\AnnouncementRepository;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationMessage;
use AulaX\Notifications\Domain\NotificationPreferences;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Notifications\Domain\Summons;
use AulaX\Notifications\Domain\SummonsReason;
use AulaX\Notifications\Domain\SummonsRepository;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-019 NOT-R01.2, R01.3, R03.3, R06.3, R07.4, NF02, ADR 0017: bulk insert,
 * 7-day cooldown dedup_key lookup, announcement read counts, CHECK constraints
 * and PostgreSQL RLS isolation.
 */
test('persists notifications, preferences, summons and announcements with bulk insert, 7-day cooldown, check constraints and RLS', function () {
    $north = tenant(['subdomain' => 'not-repo-norte', 'name' => 'Colegio Norte']);
    $director = userWithRole($north, 'Director');
    $teacher = userWithRole($north, 'Docente');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 35,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Sofía',
        'family_names' => 'Reyes',
        'sex' => 'female',
        'birth_date' => '2014-01-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V39000001',
        'status' => 'active',
    ]);

    /** @var NotificationRepository $notifs */
    $notifs = app(NotificationRepository::class);
    /** @var NotificationPreferencesRepository $prefs */
    $prefs = app(NotificationPreferencesRepository::class);
    /** @var SummonsRepository $summonsRepo */
    $summonsRepo = app(SummonsRepository::class);
    /** @var AnnouncementRepository $annRepo */
    $annRepo = app(AnnouncementRepository::class);
    /** @var InboxDirectory $inbox */
    $inbox = app(InboxDirectory::class);

    $now = new DateTimeImmutable('2026-12-01 10:00:00');

    // Announcement + bulk insert of notifications + read count aggregation.
    $annId = $annRepo->save(Announcement::create(
        $director->id,
        'Reunión de cierre',
        'Viernes 8:00 am en el auditorio.',
        AnnouncementAudience::of('institution', 'both'),
        2,
        2,
        $now,
    ));

    $notifs->saveMany([
        NotificationMessage::create($director->id, NotificationCategory::Announcement, 'Reunión de cierre', 'Viernes 8:00 am.', '/notificaciones', $now, 'announcement', $annId->value),
        NotificationMessage::create($teacher->id, NotificationCategory::Announcement, 'Reunión de cierre', 'Viernes 8:00 am.', '/notificaciones', $now, 'announcement', $annId->value),
        NotificationMessage::create($director->id, NotificationCategory::Attendance, 'Alerta asistencia', 'Por debajo del 75 %.', '/asistencia', $now, null, null, 'attendance_risk:1:1:10'),
    ]);

    expect($inbox->unreadCountFor($director->id))->toBe(2)
        ->and($inbox->unreadCountFor($teacher->id))->toBe(1)
        ->and($notifs->existsRecentWithDedupKey('attendance_risk:1:1:10', $now->modify('-7 days')))->toBeTrue()
        ->and($notifs->existsRecentWithDedupKey('attendance_risk:1:1:10', $now->modify('+1 day')))->toBeFalse();

    // Mark director's notifications read -> announcement read count becomes 1.
    $marked = $notifs->markAllReadFor($director->id, $now->modify('+5 minutes'));
    expect($marked)->toBe(2)
        ->and($inbox->unreadCountFor($director->id))->toBe(0)
        ->and($inbox->readCountsForAnnouncements([$annId->value])[$annId->value] ?? 0)->toBe(1);

    // Preferences round-trip.
    $prefs->save(NotificationPreferences::defaultsFor($teacher->id)->withEmailSettings(false, true));
    $loadedPref = $prefs->forAccount($teacher->id);
    expect($loadedPref->emailAnnouncements)->toBeFalse()
        ->and($loadedPref->emailAcademic)->toBeTrue();

    // Summons round-trip + CHECK constraint rejecting cancelled summons without cancel_reason.
    $summonsId = $summonsRepo->save(Summons::create(
        $studentId, $yearId, $sectionId, 'media_1', $director->id,
        $now->modify('+3 days'), 'Dirección', SummonsReason::Attendance, 'Conversar sobre asistencia', $now,
    ));
    expect($summonsRepo->findById($summonsId))->not->toBeNull();

    expect(fn () => DB::transaction(fn () => DB::table('summons')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade_code' => 'media_1',
        'created_by' => $director->id,
        'scheduled_at' => $now->modify('+3 days')->format('Y-m-d H:i:s'),
        'location' => 'Dirección',
        'reason_category' => 'academic',
        'detail' => 'Detalle',
        'status' => 'cancelled',
        'cancel_reason' => '   ',
    ])))->toThrow(QueryException::class);

    // RLS isolation: another institution sees nothing.
    tenant(['subdomain' => 'not-repo-sur', 'name' => 'Colegio Sur']);
    expect($inbox->unreadCountFor($teacher->id))->toBe(0)
        ->and($summonsRepo->findById($summonsId))->toBeNull()
        ->and($annRepo->listFiltered())->toBe([]);
});
