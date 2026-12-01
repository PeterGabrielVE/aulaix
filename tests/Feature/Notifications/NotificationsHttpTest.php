<?php

use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Queue;

/**
 * SPEC-019 NOT-R01, R02.3, R04, R05, R06, R07.3, NF03: full HTTP end-to-end
 * flow for internal inbox, topbar unread badge, email preferences, summons
 * lifecycle (create, request reschedule, reschedule, confirm, close, cancel),
 * immutable announcements with read counts and transactional audit trail.
 */
test('runs end-to-end inbox, preferences, summons lifecycle, immutable announcements and audit trail', function () {
    Carbon::setTestNow('2026-11-10 08:00:00');
    Queue::fake();

    $institution = tenant([
        'subdomain' => 'not-http-e2e',
        'name' => 'Colegio Comunicaciones',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');
    $guardianUser = userWithRole($institution, 'Representante');
    $otherGuardianUser = userWithRole($institution, 'Representante');
    $teacher = userWithRole($institution, 'Docente');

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
    $sectionId = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
        'guide_account_id' => $teacher->id,
    ]);

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Sofía',
        'family_names' => 'Méndez',
        'sex' => 'female',
        'birth_date' => '2018-04-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V36000101',
        'status' => 'active',
        'allergies' => 'Secreto médico privado',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade' => 'primaria_3',
        'starts_on' => '2026-09-16',
        'registered_by' => $director->id,
        'registered_at' => now(),
    ]);

    $guardianId = DB::table('guardians')->insertGetId([
        'given_names' => 'Elena',
        'family_names' => 'Méndez',
        'document_type' => 'national_id',
        'document' => 'V16000101',
        'phone' => '04141112233',
        'email' => $guardianUser->email,
        'account_id' => $guardianUser->id,
    ]);
    DB::table('guardians')->insert([
        'given_names' => 'Pedro',
        'family_names' => 'Ajeno',
        'document_type' => 'national_id',
        'document' => 'V16000102',
        'phone' => '04141112244',
        'email' => $otherGuardianUser->email,
        'account_id' => $otherGuardianUser->id,
    ]);
    DB::table('guardianships')->insert([
        'student_id' => $studentId,
        'guardian_id' => $guardianId,
        'relationship' => 'mother',
        'is_legal' => true,
        'is_primary' => true,
    ]);

    // 1. Director sends an institution announcement to guardians + teachers (NOT-R06.1, R06.4, R07.3).
    $this->actingAs($director)
        ->post(tenantUrl($institution, '/comunicados'), [
            'title' => 'Jornada de integración familiar',
            'body' => 'Invitamos a toda la comunidad este sábado a las 9:00 a. m.',
            'audience_type' => 'institution',
            'target_roles' => 'both',
        ])
        ->assertRedirect();

    $announcement = DB::table('announcements')->first();
    expect($announcement)->not->toBeNull()
        ->and($announcement->title)->toBe('Jornada de integración familiar')
        ->and(DB::table('audit_entries')->where('event_type', 'notifications.announcement.sent')->exists())->toBeTrue();

    // 2. Guardian sees topbar unread badge and inbox item; other guardian cannot mark it read (NOT-R01.1 – R01.4).
    $notifId = (int) DB::table('notifications')
        ->where('recipient_account_id', $guardianUser->id)
        ->value('id');

    $this->actingAs($guardianUser)
        ->get(tenantUrl($institution, '/notificaciones'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Notifications/Index')
            ->where('notifications.unreadCount', 1)
            ->where('inbox.total', 1)
            ->where('inbox.items.0.title', 'Jornada de integración familiar')
            ->where('preferences.emailAnnouncements', true));

    $this->actingAs($otherGuardianUser)
        ->post(tenantUrl($institution, "/notificaciones/{$notifId}/leer"))
        ->assertForbidden();

    // Guardian marks notification read and updates email preferences (NOT-R01.3, R02.3).
    $this->actingAs($guardianUser)
        ->post(tenantUrl($institution, "/notificaciones/{$notifId}/leer"))
        ->assertRedirect();

    $this->actingAs($guardianUser)
        ->put(tenantUrl($institution, '/notificaciones/preferencias'), [
            'email_announcements' => false,
            'email_academic' => true,
        ])
        ->assertRedirect();

    // Director sees readCount = 1 in announcements list (NOT-R06.3).
    $this->actingAs($director)
        ->get(tenantUrl($institution, '/comunicados'))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Announcements/Index')
            ->where('announcements.items.0.readCount', 1));

    // 3. Teacher creates summons for student in their guided section (NOT-R04.1 – R04.4).
    $this->actingAs($teacher)
        ->post(tenantUrl($institution, '/citaciones'), [
            'student_id' => $studentId,
            'scheduled_at' => '2026-11-15T10:00',
            'location' => 'Aula 3A',
            'reason_category' => 'academic',
            'detail' => 'Seguimiento del primer lapso.',
        ])
        ->assertRedirect();

    $summonsId = (int) DB::table('summons')->value('id');
    expect($summonsId)->toBeGreaterThan(0)
        ->and(DB::table('audit_entries')->where('event_type', 'notifications.summons.created')->exists())->toBeTrue();

    // Guardian requests reschedule, Director reschedules, Guardian confirms, Teacher closes (NOT-R04.5, R05.1 – R05.5).
    $this->actingAs($guardianUser)
        ->post(tenantUrl($institution, "/citaciones/{$summonsId}/solicitar-reprogramacion"), [
            'note' => 'Prefiero el lunes a las 2:00 p. m.',
        ])
        ->assertRedirect();

    $this->actingAs($director)
        ->post(tenantUrl($institution, "/citaciones/{$summonsId}/reprogramar"), [
            'scheduled_at' => '2026-11-16T14:00',
            'location' => 'Dirección',
            'reason' => 'Ajuste solicitado por el representante.',
        ])
        ->assertRedirect();

    $this->actingAs($guardianUser)
        ->post(tenantUrl($institution, "/citaciones/{$summonsId}/confirmar"))
        ->assertRedirect();

    $this->actingAs($teacher)
        ->post(tenantUrl($institution, "/citaciones/{$summonsId}/cerrar"), [
            'outcome' => 'attended',
            'outcome_notes' => 'Acuerdo de apoyo semanal firmado.',
        ])
        ->assertRedirect();

    // Final state is immutable: trying to cancel afterwards fails with validation error (NOT-R05.5).
    $this->actingAs($director)
        ->post(tenantUrl($institution, "/citaciones/{$summonsId}/cancelar"), [
            'reason' => 'Intento sobre cerrada.',
        ])
        ->assertSessionHasErrors('status');

    // Mark all read works cleanly for teacher.
    $this->actingAs($teacher)
        ->post(tenantUrl($institution, '/notificaciones/leer-todas'))
        ->assertRedirect();

    expect(DB::table('notifications')->where('recipient_account_id', $teacher->id)->whereNull('read_at')->count())->toBe(0);

    // Ensure no medical data leaked to notifications table.
    $leaked = DB::table('notifications')->where('body', 'like', '%Secreto médico%')->exists();
    expect($leaked)->toBeFalse();
});
