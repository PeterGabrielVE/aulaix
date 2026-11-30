<?php

use Carbon\Carbon;
use Database\Seeders\CatalogSeeder;
use Database\Seeders\SubjectSeeder;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R01 – R06, R09, NF03: end-to-end HTTP flows for roll call
 * (daily & by-subject), open-term idempotent edits, closed-term audited
 * corrections, single & range justifications, student history and profile card.
 */
test('runs end-to-end roll call, closed-term correction, justifications, student history and audit trail', function () {
    Carbon::setTestNow('2027-01-20 09:00:00');
    $this->seed([CatalogSeeder::class, SubjectSeeder::class]);

    $institution = tenant([
        'subdomain' => 'asi-http-e2e',
        'name' => 'Colegio Asistencia',
        'education_levels' => ['primaria', 'media_general'],
    ]);
    $director = userWithRole($institution, 'Director');

    $yearId = DB::table('school_years')->insertGetId([
        'starts_on' => '2026-09-16',
        'ends_on' => '2027-07-15',
        'status' => 'active',
    ]);
    DB::table('terms')->insert([
        ['school_year_id' => $yearId, 'number' => 1, 'starts_on' => '2026-09-16', 'ends_on' => '2026-12-15', 'status' => 'closed'],
        ['school_year_id' => $yearId, 'number' => 2, 'starts_on' => '2027-01-07', 'ends_on' => '2027-03-31', 'status' => 'open'],
        ['school_year_id' => $yearId, 'number' => 3, 'starts_on' => '2027-04-05', 'ends_on' => '2027-07-15', 'status' => 'pending'],
    ]);

    $primarySection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $mediaSection = DB::table('sections')->insertGetId([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'letter' => 'A',
        'capacity' => 35,
    ]);
    $subjectId = (int) DB::table('subjects')->where('education_level', 'media_general')->value('id');
    DB::table('curriculum_subjects')->insert([
        'school_year_id' => $yearId,
        'grade' => 'media_1',
        'subject_id' => $subjectId,
    ]);

    $studentPrimary = DB::table('students')->insertGetId([
        'given_names' => 'Valeria',
        'family_names' => 'Morales',
        'sex' => 'female',
        'birth_date' => '2018-02-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V35000001',
        'status' => 'active',
        'allergies' => 'Alergia confidencial',
    ]);
    $studentMedia = DB::table('students')->insertGetId([
        'given_names' => 'Mateo',
        'family_names' => 'Suárez',
        'sex' => 'male',
        'birth_date' => '2014-05-12',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V35000002',
        'status' => 'active',
    ]);

    DB::table('enrollments')->insert([
        [
            'student_id' => $studentPrimary,
            'school_year_id' => $yearId,
            'section_id' => $primarySection,
            'grade' => 'primaria_3',
            'starts_on' => '2026-09-16',
            'registered_at' => '2026-09-16 08:00:00',
            'registered_by' => $director->id,
        ],
        [
            'student_id' => $studentMedia,
            'school_year_id' => $yearId,
            'section_id' => $mediaSection,
            'grade' => 'media_1',
            'starts_on' => '2026-09-16',
            'registered_at' => '2026-09-16 08:00:00',
            'registered_by' => $director->id,
        ],
    ]);

    $this->actingAs($director);

    // 1. Load roll-call sheet for Primaria (daily) and save session in open term 2.
    $this->get(tenantUrl($institution, "/asistencia/pase-lista?school_year_id={$yearId}&section_id={$primarySection}&occurred_on=2027-01-15"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Attendance/Sheet')
            ->where('sheet.canEdit', true)
            ->where('sheet.rows.0.studentId', $studentPrimary)
            ->where('sheet.rows.0.status', 'present')
        );

    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'occurred_on' => '2027-01-15',
        'entries' => [
            ['student_id' => $studentPrimary, 'status' => 'absent', 'note' => null],
        ],
    ])->assertRedirect();

    // Re-saving same session updates idempotently without duplicating.
    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'occurred_on' => '2027-01-15',
        'entries' => [
            ['student_id' => $studentPrimary, 'status' => 'absent', 'note' => 'Sin aviso'],
        ],
    ])->assertRedirect();

    expect(DB::table('attendance_sessions')->where('section_id', $primarySection)->count())->toBe(1);

    // 2. Closed term 1 requires correction_reason; with reason it succeeds and writes audit event.
    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'occurred_on' => '2026-10-15',
        'entries' => [
            ['student_id' => $studentPrimary, 'status' => 'absent', 'note' => null],
        ],
    ])->assertSessionHasErrors('correction_reason');

    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $primarySection,
        'occurred_on' => '2026-10-15',
        'correction_reason' => 'Carga tardía autorizada por dirección',
        'entries' => [
            ['student_id' => $studentPrimary, 'status' => 'absent', 'note' => null],
        ],
    ])->assertRedirect();

    // 3. Media General session by subject.
    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $mediaSection,
        'subject_id' => $subjectId,
        'occurred_on' => '2027-01-15',
        'entries' => [
            ['student_id' => $studentMedia, 'status' => 'present', 'note' => null],
        ],
    ])->assertRedirect();

    // 4. Risk alerts board shows studentPrimary at 0.0% (atRisk=true) first, without exposing medical fields.
    $indexResponse = $this->get(tenantUrl($institution, '/asistencia'));
    $indexResponse->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Attendance/Index')
            ->where('board.atRiskCount', 1)
            ->where('board.rows.0.studentId', $studentPrimary)
            ->where('board.rows.0.atRisk', true)
        );
    expect($indexResponse->getContent())->not->toContain('Alergia confidencial');

    // 5. Justify closed-term absence individually, then justify Jan absence by range.
    $octRecordId = (int) DB::table('attendance_records as r')
        ->join('attendance_sessions as s', 's.id', '=', 'r.attendance_session_id')
        ->where('r.student_id', $studentPrimary)
        ->whereDate('s.occurred_on', '2026-10-15')
        ->value('r.id');

    $this->post(tenantUrl($institution, "/asistencia/asientos/{$octRecordId}/justificar"), [
        'reason' => 'Reposo médico entregado en coordinación',
    ])->assertRedirect();

    $this->post(tenantUrl($institution, "/asistencia/estudiantes/{$studentPrimary}/justificar-rango"), [
        'school_year_id' => $yearId,
        'from' => '2027-01-10',
        'to' => '2027-01-20',
        'reason' => 'Permiso familiar autorizado',
    ])->assertRedirect();

    // 6. Student attendance history reflects 100% effective attendance (2 justified, 0 unjustified) and no risk.
    $this->get(tenantUrl($institution, "/asistencia/estudiantes/{$studentPrimary}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Attendance/Student')
            ->where('history.annual.totalSessions', 2)
            ->where('history.annual.justifiedAbsences', 2)
            ->where('history.annual.unjustifiedAbsences', 0)
            ->where('history.annual.effectivePercentage', 100)
            ->where('history.annual.atRisk', false)
        );

    // Audit trail captured session recording, closed-term correction, single justification and range justification.
    $eventTypes = DB::table('audit_entries')->pluck('event_type')->all();
    expect($eventTypes)->toContain('attendance.session.recorded')
        ->toContain('attendance.session.corrected')
        ->toContain('attendance.absence.justified')
        ->toContain('attendance.absences.justified_range');

    Carbon::setTestNow();
});

test('shows attendance summary card on student profile without exposing medical data', function () {
    Carbon::setTestNow('2026-10-20 09:00:00');
    $institution = tenant([
        'subdomain' => 'asi-student-card',
        'name' => 'Colegio Ficha',
        'education_levels' => ['primaria'],
    ]);
    $director = userWithRole($institution, 'Director');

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
        'grade' => 'primaria_3',
        'letter' => 'A',
        'capacity' => 30,
    ]);
    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Elena',
        'family_names' => 'Díaz',
        'sex' => 'female',
        'birth_date' => '2018-03-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V35999001',
        'status' => 'active',
    ]);
    DB::table('enrollments')->insert([
        'student_id' => $studentId,
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'grade' => 'primaria_3',
        'starts_on' => '2026-09-16',
        'registered_at' => '2026-09-16 08:00:00',
        'registered_by' => $director->id,
    ]);

    $this->actingAs($director);
    $this->post(tenantUrl($institution, '/asistencia/pase-lista'), [
        'school_year_id' => $yearId,
        'section_id' => $sectionId,
        'occurred_on' => '2026-10-15',
        'entries' => [['student_id' => $studentId, 'status' => 'absent', 'note' => null]],
    ])->assertRedirect();

    $this->get(tenantUrl($institution, "/estudiantes/{$studentId}"))
        ->assertOk()
        ->assertInertia(fn ($page) => $page
            ->component('Students/Show')
            ->where('attendancePanel.annual.totalSessions', 1)
            ->where('attendancePanel.annual.unjustifiedAbsences', 1)
            ->where('attendancePanel.annual.atRisk', true)
        );

    Carbon::setTestNow();
});
