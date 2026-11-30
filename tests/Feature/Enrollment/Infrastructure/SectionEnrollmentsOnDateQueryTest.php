<?php

use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-018 ASI-R01.4, R02.4, R02.6: section roster on a specific date includes
 * active students and students withdrawn on/after that date, excluding
 * annulled enrollments and students withdrawn before or enrolled after it.
 */
test('returns students actively enrolled in a section on a given date excluding annulments and prior withdrawals', function () {
    $institution = tenant(['subdomain' => 'enr-date-roster']);
    $actor = userWithRole($institution, 'Administrador');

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

    $makeStudent = function (string $idNum): int {
        return DB::table('students')->insertGetId([
            'given_names' => 'Alumno',
            'family_names' => $idNum,
            'sex' => 'male',
            'birth_date' => '2018-04-10',
            'nationality' => 'V',
            'identification_type' => 'national_id',
            'identification' => $idNum,
            'status' => 'active',
        ]);
    };

    $activeStudent = $makeStudent('V33000001');
    $withdrawnAfter = $makeStudent('V33000002');
    $withdrawnBefore = $makeStudent('V33000003');
    $enrolledAfter = $makeStudent('V33000004');
    $annulled = $makeStudent('V33000005');

    $insertEnrollment = function (int $studentId, array $overrides) use ($yearId, $sectionId, $actor): void {
        DB::table('enrollments')->insert([
            'student_id' => $studentId,
            'school_year_id' => $yearId,
            'section_id' => $sectionId,
            'grade' => 'primaria_3',
            'starts_on' => '2026-09-16',
            'registered_at' => '2026-09-16 08:00:00',
            'registered_by' => $actor->id,
            ...$overrides,
        ]);
    };

    $insertEnrollment($activeStudent, []);
    $insertEnrollment($withdrawnAfter, ['ends_on' => '2026-10-20', 'end_reason' => 'withdrawal']);
    $insertEnrollment($withdrawnBefore, ['ends_on' => '2026-10-10', 'end_reason' => 'withdrawal']);
    $insertEnrollment($enrolledAfter, ['starts_on' => '2026-10-25']);
    $insertEnrollment($annulled, [
        'ends_on' => '2026-09-18',
        'end_reason' => 'annulled',
        'annulled_at' => '2026-09-18 10:00:00',
        'annulled_by' => $actor->id,
        'annulment_reason' => 'typing_error',
    ]);

    /** @var SectionEnrollmentsOnDateQuery $query */
    $query = app(SectionEnrollmentsOnDateQuery::class);

    $onOct15 = $query->studentIdsOnDate($yearId, $sectionId, '2026-10-15');
    sort($onOct15);

    expect($onOct15)->toBe([$activeStudent, $withdrawnAfter])
        ->and($query->studentPlacementsInYear($yearId, $withdrawnAfter))->toHaveCount(1)
        ->and($query->enrolledYearIdsOf($activeStudent))->toBe([$yearId])
        ->and($query->enrolledYearIdsOf($annulled))->toBe([]);
});
