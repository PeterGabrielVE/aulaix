<?php

declare(strict_types=1);

use AulaX\GuardianPortal\Application\DownloadStudentDocument\DownloadStudentDocumentQuery;
use AulaX\GuardianPortal\Application\DownloadStudentDocument\PortalPdfDownload;
use AulaX\GuardianPortal\Application\ListRepresentedStudents\ListRepresentedStudentsQuery;
use AulaX\GuardianPortal\Application\ShowStudentPortal\ShowStudentPortalQuery;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\NotFound;
use Tests\Fixtures\GuardianPortal\FakeGuardianPortalWorld;

/**
 * SPEC-020 POR-R01 – R05, R07.1 – R07.3, POR-NF03: application use cases for
 * represented cards, full student portal view (year selector, in-progress term
 * policy, attendance, valid documents, summons) and ownership-checked PDF download.
 */
test('composes represented student cards, full multi-level portal view and ownership-checked PDF downloads', function () {
    $world = new FakeGuardianPortalWorld;
    $world->links = [
        10 => [101, 102],
        11 => [201],
    ];
    $world->profiles = [
        101 => [
            'id' => 101, 'givenNames' => 'Sofía', 'familyNames' => 'Rojas', 'sex' => 'female',
            'birthDate' => '2013-02-01', 'nationality' => 'V', 'identificationType' => 'national_id',
            'identification' => 'V35000101', 'address' => 'Caracas', 'emergencyPhone' => '04141111111',
            'status' => 'active', 'guardians' => [['name' => 'Ana Rojas', 'relationship' => 'mother', 'isLegal' => true]],
        ],
        102 => [
            'id' => 102, 'givenNames' => 'Mateo', 'familyNames' => 'Rojas', 'sex' => 'male',
            'birthDate' => '2018-05-01', 'nationality' => 'V', 'identificationType' => 'school_id',
            'identification' => '1182000102', 'address' => 'Caracas', 'emergencyPhone' => '04141111111',
            'status' => 'withdrawn', 'guardians' => [['name' => 'Ana Rojas', 'relationship' => 'mother', 'isLegal' => true]],
        ],
        201 => [
            'id' => 201, 'givenNames' => 'Otro', 'familyNames' => 'Alumno', 'sex' => 'male',
            'birthDate' => '2013-01-01', 'nationality' => 'V', 'identificationType' => 'national_id',
            'identification' => 'V35000201', 'address' => null, 'emergencyPhone' => null,
            'status' => 'active', 'guardians' => [],
        ],
    ];
    $world->enrolledYears = [
        101 => [
            ['id' => 1, 'name' => '2025-2026', 'status' => 'closed', 'startsOn' => '2025-09-16', 'termStatuses' => [1 => 'closed', 2 => 'closed', 3 => 'closed']],
            ['id' => 2, 'name' => '2026-2027', 'status' => 'active', 'startsOn' => '2026-09-16', 'termStatuses' => [1 => 'closed', 2 => 'open', 3 => 'pending']],
        ],
        102 => [
            ['id' => 1, 'name' => '2025-2026', 'status' => 'closed', 'startsOn' => '2025-09-16', 'termStatuses' => [1 => 'closed', 2 => 'closed', 3 => 'closed']],
        ],
    ];
    $world->placements = [
        '2:101' => ['sectionId' => 20, 'gradeCode' => 'media_1', 'gradeName' => '1.er año', 'level' => 'media_general', 'letter' => 'A', 'sectionLabel' => '1.er año «A»'],
        '1:101' => ['sectionId' => 10, 'gradeCode' => 'primaria_6', 'gradeName' => '6.º grado', 'level' => 'primaria', 'letter' => 'B', 'sectionLabel' => '6.º grado «B»'],
        '1:102' => ['sectionId' => 11, 'gradeCode' => 'primaria_2', 'gradeName' => '2.º grado', 'level' => 'primaria', 'letter' => 'A', 'sectionLabel' => '2.º grado «A»'],
    ];
    $world->progress = [
        '101:2' => [
            'level' => 'media_general',
            'mediaSubjects' => [[
                'subjectId' => 5,
                'subjectName' => 'Matemática',
                'terms' => [
                    1 => ['term' => 1, 'average' => '16', 'activities' => [['name' => 'Prueba 1', 'date' => '2026-10-10', 'weight' => 100.0, 'display' => '16']]],
                    2 => ['term' => 2, 'average' => 'En curso', 'activities' => [['name' => 'Taller 1', 'date' => '2027-01-15', 'weight' => 50.0, 'display' => '18']]],
                    3 => ['term' => 3, 'average' => null, 'activities' => []],
                ],
                'finalScore' => '17',
                'revision' => null,
                'finalAfterRevision' => '17',
                'failed' => false,
            ]],
            'pendings' => [],
            'primaryMarks' => [],
            'initialReports' => [],
        ],
        '101:1' => [
            'level' => 'primaria',
            'mediaSubjects' => [],
            'pendings' => [],
            'primaryMarks' => [
                '1' => ['literal' => 'A', 'description' => 'Excelente.', 'incomplete' => false],
                'final' => ['literal' => 'A', 'description' => 'Promovida.', 'incomplete' => false],
            ],
            'initialReports' => [],
        ],
    ];
    $world->riskFlags = [101 => true, 102 => false];
    $world->documents = [
        101 => [
            ['id' => 50, 'kind' => 'term_report', 'kindLabel' => 'Boleta de lapso', 'schoolYearId' => 2, 'term' => 1, 'periodLabel' => 'Lapso 1 (2026-2027)', 'issuedAt' => '2026-12-16 10:00', 'expiresAt' => null],
            ['id' => 51, 'kind' => 'final_report', 'kindLabel' => 'Boleta final', 'schoolYearId' => 1, 'term' => null, 'periodLabel' => 'Final (2025-2026)', 'issuedAt' => '2026-07-16 10:00', 'expiresAt' => null],
        ],
    ];
    $world->pdfs = [
        '101:50' => new PortalPdfDownload('%PDF-1.4 boleta', 'boleta-50.pdf'),
    ];
    $world->summons = [
        101 => [[
            'id' => 9, 'scheduledAt' => '2026-11-20T09:00:00+00:00', 'location' => 'Dirección',
            'reasonCategory' => 'attendance', 'reasonLabel' => 'Asistencia', 'detail' => 'Seguimiento',
            'status' => 'pending', 'statusLabel' => 'Pendiente', 'isFinal' => false,
            'createdByName' => 'Dir. Luis', 'rescheduleRequestNote' => null, 'outcomeNotes' => null, 'cancelReason' => null,
        ]],
    ];
    $world->corrections = [
        10 => [['id' => 1, 'guardianName' => 'Ana Rojas', 'studentName' => 'Sofía Rojas', 'text' => 'Actualizar teléfono', 'status' => 'pending', 'submittedOn' => '2026-11-01']],
    ];

    $list = new ListRepresentedStudentsQuery($world, $world, $world, $world, $world);
    $show = new ShowStudentPortalQuery($world, $world, $world, $world, $world, $world);
    $download = new DownloadStudentDocumentQuery($world, $world);

    // 1. Represented list aggregates placements, risk, pending summons and valid documents (POR-R01.1, R06.1, R06.2).
    $index = $list(10);
    expect($index->students)->toHaveCount(2)
        ->and($index->students[0]->sectionLabel)->toBe('1.er año «A»')
        ->and($index->students[0]->attendanceAtRisk)->toBeTrue()
        ->and($index->students[0]->pendingSummonsCount)->toBe(1)
        ->and($index->students[0]->validDocumentsCount)->toBe(1)
        ->and($index->pendingSummonsTotal)->toBe(1)
        ->and($index->pendingCorrectionsTotal)->toBe(1);

    // 2. Active year portal view marks open term 2 as inProgress and hides provisional final (POR-R02.1, R02.4).
    $activeView = $show(10, 101);
    expect($activeView->selectedYearId)->toBe(2)
        ->and($activeView->academics['canShowFinal'])->toBeFalse()
        ->and($activeView->academics['mediaSubjects'][0]['terms'][2]['inProgress'])->toBeTrue()
        ->and($activeView->academics['mediaSubjects'][0]['finalScore'])->toBeNull()
        ->and($activeView->documents)->toHaveCount(1)
        ->and($activeView->documents[0]['id'])->toBe(50)
        ->and($activeView->summons)->toHaveCount(1);

    // 3. Switching to closed year 1 shows Primary final literal and closed-year documents (POR-R01.3, R02.2).
    $closedView = $show(10, 101, requestedYearId: 1);
    expect($closedView->selectedYearId)->toBe(1)
        ->and($closedView->academics['level'])->toBe('primaria')
        ->and($closedView->academics['primary']['final']['literal'])->toBe('A')
        ->and($closedView->documents[0]['id'])->toBe(51);

    // 4. Retired student defaults to most recent closed year (POR-R01.4).
    expect($show(10, 102)->selectedYearId)->toBe(1);

    // 5. Ownership & download guards: guardian 10 cannot view student 201 or download missing/foreign docs (POR-R04.4, R07.2).
    expect(fn () => $show(10, 201))->toThrow(AuthorizationDenied::class)
        ->and(fn () => $download(10, 201, 50))->toThrow(AuthorizationDenied::class)
        ->and(fn () => $download(10, 101, 999))->toThrow(NotFound::class)
        ->and($download(10, 101, 50)->bytes)->toBe('%PDF-1.4 boleta');
});
