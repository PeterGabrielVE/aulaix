<?php

use AulaX\Notifications\Application\Announcements\SendAnnouncementCommand;
use AulaX\Notifications\Application\Announcements\SendAnnouncementHandler;
use AulaX\Notifications\Application\Inbox\ListInboxNotificationsQuery;
use AulaX\Notifications\Application\Inbox\UnreadNotificationCountQuery;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * SPEC-019 NOT-NF02:
 *  - Inbox page + unread badge query < 100 ms with indexed SQL.
 *  - 200-recipient institutional announcement < 500 ms with bulk insert (no N+1).
 */
test('meets inbox latency and 200-recipient bulk announcement performance budgets', function () {
    Queue::fake();

    $institution = tenant([
        'subdomain' => 'not-perf',
        'name' => 'Colegio Rendimiento Notificaciones',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');
    $this->actingAs($director);

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 250,
        'capacity_reason' => 'Prueba de carga para comunicado masivo.',
    ]);

    $nowTs = now()->toDateTimeString();
    $passwordHash = bcrypt('secret');

    // Seed 200 active students + 200 guardians with active accounts in the institution.
    leaveTenant();
    $userRows = [];
    for ($i = 1; $i <= 200; $i++) {
        $userRows[] = [
            'name' => "Representante {$i}",
            'email' => "rep-perf-{$i}@example.com",
            'password' => $passwordHash,
            'email_verified_at' => $nowTs,
            'created_at' => $nowTs,
            'updated_at' => $nowTs,
        ];
    }
    DB::table('users')->insert($userRows);
    $accountIds = DB::table('users')
        ->where('email', 'like', 'rep-perf-%@example.com')
        ->orderBy('id')
        ->pluck('id')
        ->all();

    useTenant($institution);
    $this->actingAs($director);

    $memberships = [];
    $guardians = [];
    $students = [];
    foreach ($accountIds as $idx => $accountId) {
        $n = $idx + 1;
        $memberships[] = [
            'user_id' => $accountId,
            'status' => 'active',
            'created_at' => $nowTs,
            'updated_at' => $nowTs,
        ];
        $guardians[] = [
            'given_names' => 'Representante',
            'family_names' => sprintf('Familia %03d', $n),
            'document_type' => 'national_id',
            'document' => sprintf('V20%06d', $n),
            'phone' => sprintf('0414%07d', $n),
            'email' => "rep-perf-{$n}@example.com",
            'account_id' => $accountId,
            'created_at' => $nowTs,
            'updated_at' => $nowTs,
        ];
        $students[] = [
            'given_names' => 'Estudiante',
            'family_names' => sprintf('Familia %03d', $n),
            'sex' => $n % 2 === 0 ? 'female' : 'male',
            'birth_date' => '2018-04-10',
            'nationality' => 'V',
            'identification_type' => 'national_id',
            'identification' => sprintf('V39%06d', $n),
            'status' => 'active',
            'created_at' => $nowTs,
            'updated_at' => $nowTs,
        ];
    }
    DB::table('institution_memberships')->insert($memberships);
    DB::table('guardians')->insert($guardians);
    DB::table('students')->insert($students);

    $guardianIds = DB::table('guardians')->where('document', 'like', 'V20%')->orderBy('id')->pluck('id')->all();
    $studentIds = DB::table('students')->where('identification', 'like', 'V39%')->orderBy('id')->pluck('id')->all();

    $enrollments = [];
    $guardianships = [];
    foreach ($studentIds as $idx => $studentId) {
        $enrollments[] = [
            'student_id' => $studentId,
            'school_year_id' => $yearId,
            'section_id' => $sectionId,
            'grade' => 'primaria_3',
            'starts_on' => '2026-09-16',
            'registered_by' => $director->id,
            'registered_at' => $nowTs,
        ];
        $guardianships[] = [
            'student_id' => $studentId,
            'guardian_id' => $guardianIds[$idx],
            'relationship' => 'mother',
            'is_legal' => true,
            'is_primary' => true,
        ];
    }
    DB::table('enrollments')->insert($enrollments);
    DB::table('guardianships')->insert($guardianships);

    expect($accountIds)->toHaveCount(200)
        ->and($guardianIds)->toHaveCount(200)
        ->and($studentIds)->toHaveCount(200);

    // 1. Send announcement to 200 guardians: must finish < 500 ms with constant query count (bulk insert, no N+1).
    /** @var SendAnnouncementHandler $sendAnnouncement */
    $sendAnnouncement = app(SendAnnouncementHandler::class);

    // Warm up PHP autoloader before timing (matches OPcache in production).
    $sendAnnouncement(new SendAnnouncementCommand(
        title: 'Warmup',
        body: 'Precarga de clases.',
        audienceType: 'section',
        targetRoles: 'teachers',
        audienceSectionId: $sectionId,
    ));

    DB::flushQueryLog();
    DB::enableQueryLog();
    $startSend = hrtime(true);
    $announcementId = $sendAnnouncement(new SendAnnouncementCommand(
        title: 'Circular masiva de prueba',
        body: 'Comunicado para las 200 familias de 3.er grado.',
        audienceType: 'section',
        targetRoles: 'guardians',
        audienceSectionId: $sectionId,
    ));
    $sendMs = (hrtime(true) - $startSend) / 1_000_000;
    $sendQueries = count(DB::getQueryLog());
    DB::disableQueryLog();

    expect(DB::table('notifications')->where('source_id', $announcementId->value)->count())->toBe(200)
        ->and($sendMs)->toBeLessThan(500.0)
        ->and($sendQueries)->toBeLessThan(35);

    // 2. Seed 100 inbox notifications for director and measure unreadCount + inbox page < 100 ms.
    $inboxRows = [];
    for ($i = 1; $i <= 100; $i++) {
        $inboxRows[] = [
            'recipient_account_id' => $director->id,
            'category' => 'announcement',
            'title' => "Notificación #{$i}",
            'body' => 'Contenido de prueba para latencia de bandeja.',
            'action_url' => '/notificaciones',
            'read_at' => $i <= 50 ? $nowTs : null,
            'created_at' => $nowTs,
        ];
    }
    DB::table('notifications')->insert($inboxRows);

    /** @var UnreadNotificationCountQuery $unreadQuery */
    $unreadQuery = app(UnreadNotificationCountQuery::class);
    /** @var ListInboxNotificationsQuery $listInbox */
    $listInbox = app(ListInboxNotificationsQuery::class);

    $startInbox = hrtime(true);
    $unread = $unreadQuery();
    $page = $listInbox(onlyUnread: false, page: 1);
    $inboxMs = (hrtime(true) - $startInbox) / 1_000_000;

    expect($unread)->toBe(50)
        ->and($page->items)->toHaveCount(20)
        ->and($page->total)->toBe(100)
        ->and($inboxMs)->toBeLessThan(100.0);
})->group('perf');
