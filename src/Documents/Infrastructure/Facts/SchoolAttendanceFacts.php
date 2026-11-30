<?php

declare(strict_types=1);

namespace AulaX\Documents\Infrastructure\Facts;

use AulaX\Attendance\Application\Summary\StudentAttendanceSummaryQuery;
use AulaX\Attendance\Application\Summary\TermAttendanceSummaryView;
use AulaX\Documents\Application\Port\AttendanceFacts;

/**
 * Reads attendance summaries strictly through Attendance\Application
 * (constitution A-06, SPEC-018 ASI-R07.1 – R07.3).
 */
final readonly class SchoolAttendanceFacts implements AttendanceFacts
{
    public function __construct(private StudentAttendanceSummaryQuery $query) {}

    public function summariesForStudents(int $schoolYearId, array $studentIds): array
    {
        $views = $this->query->forStudents($studentIds, $schoolYearId);
        $mapped = [];

        foreach ($views as $studentId => $summary) {
            $terms = [];

            foreach ($summary->terms as $termNumber => $termView) {
                $terms[$termNumber] = self::mapCounts($termView);
            }

            $mapped[$studentId] = [
                'terms' => $terms,
                'annual' => self::mapCounts($summary->annual),
            ];
        }

        return $mapped;
    }

    /**
     * @return array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}
     */
    private static function mapCounts(TermAttendanceSummaryView $view): array
    {
        return [
            'total' => $view->totalSessions,
            'present' => $view->present,
            'late' => $view->late,
            'unjustified' => $view->unjustifiedAbsences,
            'justified' => $view->justifiedAbsences,
            'percentage' => $view->effectivePercentage,
        ];
    }
}
