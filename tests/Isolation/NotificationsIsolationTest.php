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
use AulaX\Notifications\Infrastructure\Mail\DeliverNotificationEmailJob;
use AulaX\Tenancy\Application\TenantActivator;
use AulaX\Tenancy\Application\TenantContext;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionMapper;
use AulaX\Tenancy\Infrastructure\Persistence\InstitutionModel as Institution;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Mail;

/**
 * SPEC-019 NOT-R02.2, NOT-R07.4, NOT-R07.5, NOT-R07.6 (ADR 0017):
 * real two-institution isolation against committed PostgreSQL rows (runs under
 * both direct Postgres and PgBouncer `--group=rls`), plus queued email discard
 * when the institution is inactive.
 */
test('isolates notifications, preferences, summons, announcements and queued emails across institutions under PostgreSQL and PgBouncer', function () {
    $north = Institution::factory()->create(['subdomain' => 'not-iso-norte', 'name' => 'Colegio Norte']);
    $south = Institution::factory()->create(['subdomain' => 'not-iso-sur', 'name' => 'Colegio Sur']);
    $northCtx = TenantContext::of(InstitutionMapper::toDomain($north));
    $southCtx = TenantContext::of(InstitutionMapper::toDomain($south));

    $actorId = DB::table('users')->insertGetId([
        'name' => 'Usuario Multi',
        'email' => 'multi-not-iso@example.com',
        'password' => bcrypt('secret'),
        'created_at' => now(),
        'updated_at' => now(),
    ]);

    $activator = app(TenantActivator::class);
    $notifRepo = app(NotificationRepository::class);
    $prefRepo = app(NotificationPreferencesRepository::class);
    $summonsRepo = app(SummonsRepository::class);
    $announcementRepo = app(AnnouncementRepository::class);
    $inboxDir = app(InboxDirectory::class);

    $seeded = $activator->within($northCtx, function () use ($notifRepo, $prefRepo, $summonsRepo, $announcementRepo, $actorId): array {
        $now = new DateTimeImmutable('2026-11-10 09:00:00');
        $yearId = DB::table('school_years')->insertGetId([
            'starts_on' => '2026-09-16',
            'ends_on' => '2027-07-15',
            'status' => 'active',
        ]);
        $sectionId = DB::table('sections')->insertGetId([
            'school_year_id' => $yearId,
            'grade' => 'primaria_3',
            'letter' => 'A',
            'capacity' => 30,
        ]);
        $studentId = DB::table('students')->insertGetId([
            'given_names' => 'Elena',
            'family_names' => 'Norte',
            'sex' => 'female',
            'birth_date' => '2018-01-01',
            'nationality' => 'V',
            'identification_type' => 'national_id',
            'identification' => 'V39111222',
            'status' => 'active',
        ]);

        $notifId = $notifRepo->save(NotificationMessage::create(
            recipientAccountId: $actorId,
            category: NotificationCategory::Announcement,
            title: 'Aviso exclusivo del Norte',
            body: 'Solo visible en Colegio Norte.',
            actionUrl: '/notificaciones',
            createdAt: $now,
        ));
        $prefRepo->save(new NotificationPreferences($actorId, emailAnnouncements: false, emailAcademic: false));
        $summonsId = $summonsRepo->save(Summons::create(
            studentId: $studentId,
            schoolYearId: $yearId,
            sectionId: $sectionId,
            gradeCode: 'primaria_3',
            createdBy: $actorId,
            scheduledAt: new DateTimeImmutable('2026-11-20 09:00:00'),
            location: 'Dirección Norte',
            reasonCategory: SummonsReason::Academic,
            detail: 'Citación exclusiva del Norte.',
            now: $now,
        ));
        $announcementId = $announcementRepo->save(Announcement::create(
            authorAccountId: $actorId,
            title: 'Circular Norte',
            body: 'Solo para Norte.',
            audience: AnnouncementAudience::of('institution', 'both'),
            recipientCount: 1,
            accountRecipientCount: 1,
            sentAt: $now,
        ));

        return compact('notifId', 'summonsId', 'announcementId');
    });

    // North sees all 4 tables and custom preferences.
    $northCheck = $activator->within($northCtx, fn () => [
        'unread' => $inboxDir->unreadCountFor($actorId),
        'prefs' => $prefRepo->forAccount($actorId),
        'summons' => $summonsRepo->findById($seeded['summonsId']),
        'announcements' => $announcementRepo->listFiltered(),
    ]);
    expect($northCheck['unread'])->toBe(1)
        ->and($northCheck['prefs']->emailAnnouncements)->toBeFalse()
        ->and($northCheck['summons'])->not->toBeNull()
        ->and($northCheck['announcements'])->toHaveCount(1);

    // South sees ZERO rows across all 4 tables — even for the exact same account_id!
    $southCheck = $activator->within($southCtx, fn () => [
        'notifById' => $notifRepo->findById($seeded['notifId']),
        'unread' => $inboxDir->unreadCountFor($actorId),
        'prefs' => $prefRepo->forAccount($actorId),
        'summonsById' => $summonsRepo->findById($seeded['summonsId']),
        'announcements' => $announcementRepo->listFiltered(),
        'rawNotifications' => DB::table('notifications')->count(),
        'rawPreferences' => DB::table('notification_preferences')->count(),
        'rawSummons' => DB::table('summons')->count(),
        'rawAnnouncements' => DB::table('announcements')->count(),
    ]);

    expect($southCheck['notifById'])->toBeNull()
        ->and($southCheck['unread'])->toBe(0)
        ->and($southCheck['prefs']->emailAnnouncements)->toBeTrue()
        ->and($southCheck['summonsById'])->toBeNull()
        ->and($southCheck['announcements'])->toBeEmpty()
        ->and($southCheck['rawNotifications'])->toBe(0)
        ->and($southCheck['rawPreferences'])->toBe(0)
        ->and($southCheck['rawSummons'])->toBe(0)
        ->and($southCheck['rawAnnouncements'])->toBe(0);

    // Queued email job for an inactive institution is silently discarded by RunInInstitution (NOT-R07.5, R07.6).
    $inactive = Institution::factory()->inactive()->create(['subdomain' => 'not-iso-inactivo', 'name' => 'Colegio Inactivo']);
    Mail::fake();
    DeliverNotificationEmailJob::dispatch(
        tenantId: $inactive->id,
        recipientEmail: 'familia@example.com',
        recipientName: 'Familia',
        recipientAccountId: $actorId,
        category: NotificationCategory::Announcement->value,
        title: 'No debe enviarse',
        bodyText: 'Plantel inactivo.',
        actionUrl: null,
    );
    Mail::assertNothingSent();
});
