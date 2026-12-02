<?php

declare(strict_types=1);

namespace AulaX\Evaluation\Application\Progress;

use AulaX\Evaluation\Application\StudentPendings\StudentPendingView;

/**
 * Full academic progress snapshot for one student in a school year across
 * Inicial, Primaria or Media General (SPEC-020 POR-R02.1 – R02.6).
 */
final readonly class AcademicProgressView
{
    /**
     * @param  list<array{
     *     subjectId: int,
     *     subjectName: string,
     *     terms: array<int, array{
     *         term: int,
     *         average: ?string,
     *         activities: list<array{name: string, date: ?string, weight: float, display: string}>
     *     }>,
     *     finalScore: ?string,
     *     revision: ?string,
     *     finalAfterRevision: ?string,
     *     failed: bool
     * }>  $mediaSubjects
     * @param  list<StudentPendingView>  $pendings
     * @param  array<string, array{literal: ?string, description: ?string, incomplete: bool}>  $primaryMarks
     * @param  array<string, array{description: ?string, incomplete: bool}>  $initialReports
     */
    public function __construct(
        public int $studentId,
        public int $schoolYearId,
        public string $level,
        public array $mediaSubjects = [],
        public array $pendings = [],
        public array $primaryMarks = [],
        public array $initialReports = [],
    ) {}
}
