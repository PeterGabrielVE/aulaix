<?php

use AulaX\IdentityAccess\Application\Members\ActiveMembersByRoleQuery;
use AulaX\Students\Application\GuardianContacts\StudentGuardianContactsQuery;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-019 NOT-R03.1, R03.2, R04.4, NF03: public cross-module contact queries
 * resolve active staff by role and guardian contacts (with onlyLegal filter)
 * without exposing medical data.
 */
test('resolves active members by role and legal guardian contacts without health data', function () {
    $institution = tenant(['subdomain' => 'not-src-queries']);
    $teacher = userWithRole($institution, 'Docente');
    $coordinator = userWithRole($institution, 'Coordinador');
    userWithRole($institution, 'Representante');

    /** @var ActiveMembersByRoleQuery $membersByRole */
    $membersByRole = app(ActiveMembersByRoleQuery::class);
    $staff = $membersByRole(['Docente', 'Coordinador']);
    $staffIds = array_column($staff, 'accountId');
    sort($staffIds);

    $expected = [$teacher->id, $coordinator->id];
    sort($expected);
    expect($staffIds)->toBe($expected);

    $studentId = DB::table('students')->insertGetId([
        'given_names' => 'Lucas',
        'family_names' => 'Pérez',
        'sex' => 'male',
        'birth_date' => '2016-04-10',
        'nationality' => 'V',
        'identification_type' => 'national_id',
        'identification' => 'V39000101',
        'status' => 'active',
        'allergies' => 'Secreto médico',
    ]);
    $legalGuardian = DB::table('guardians')->insertGetId([
        'given_names' => 'Ana',
        'family_names' => 'Pérez',
        'document_type' => 'national_id',
        'document' => 'V14000001',
        'phone' => '04141111111',
        'email' => 'ana.legal@example.com',
    ]);
    $otherGuardian = DB::table('guardians')->insertGetId([
        'given_names' => 'Carlos',
        'family_names' => 'Pérez',
        'document_type' => 'national_id',
        'document' => 'V14000002',
        'phone' => '04142222222',
        'email' => 'carlos.emerg@example.com',
    ]);
    DB::table('guardianships')->insert([
        ['student_id' => $studentId, 'guardian_id' => $legalGuardian, 'relationship' => 'mother', 'is_legal' => true, 'is_primary' => true],
        ['student_id' => $studentId, 'guardian_id' => $otherGuardian, 'relationship' => 'other', 'is_legal' => false, 'is_primary' => false],
    ]);

    /** @var StudentGuardianContactsQuery $guardianQuery */
    $guardianQuery = app(StudentGuardianContactsQuery::class);

    $all = $guardianQuery->forStudents([$studentId], onlyLegal: false)[$studentId] ?? [];
    $legalOnly = $guardianQuery->forStudents([$studentId], onlyLegal: true)[$studentId] ?? [];

    expect($all)->toHaveCount(2)
        ->and($legalOnly)->toHaveCount(1)
        ->and($legalOnly[0]['email'])->toBe('ana.legal@example.com')
        ->and($legalOnly[0])->not->toHaveKey('allergies');
});
