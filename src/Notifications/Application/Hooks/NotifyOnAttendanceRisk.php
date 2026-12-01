<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Hooks;

use AulaX\Attendance\Application\Port\AttendanceRecordedHook;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Port\AttendanceRiskFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Shared\Domain\Clock;

/**
 * Automatic trigger when attendance is recorded and one or more students fall
 * strictly below 75 % effective attendance (SPEC-019 NOT-R03.2, R03.3, R03.5;
 * ADR 0012 / ADR 0017). Enforces a 7-day cooldown per (schoolYear, term, student).
 */
final readonly class NotifyOnAttendanceRisk implements AttendanceRecordedHook
{
    public function __construct(
        private AttendanceRiskFacts $risk,
        private AudienceDirectory $audience,
        private NotificationRepository $notifications,
        private DispatchNotificationService $dispatcher,
        private Clock $clock,
    ) {}

    public function onSessionRecorded(
        int $schoolYearId,
        int $term,
        int $sectionId,
        string $gradeCode,
        array $studentIds,
    ): void {
        $atRisk = $this->risk->studentsAtRisk($schoolYearId, $term, $studentIds);

        if ($atRisk === []) {
            return;
        }

        $now = $this->clock->now();
        $cooldownSince = $now->modify('-7 days');
        $riskStudentIds = array_keys($atRisk);
        $identities = $this->audience->studentIdentities($riskStudentIds);
        $coordinators = $this->audience->coordinatorsForGradeOrLeadership($schoolYearId, $gradeCode);

        foreach ($atRisk as $studentId => $percentages) {
            $dedupKey = "attendance_risk:{$schoolYearId}:{$term}:{$studentId}";

            if ($this->notifications->existsRecentWithDedupKey($dedupKey, $cooldownSince)) {
                continue;
            }

            $guardians = $this->audience->guardiansOfStudents([$studentId], onlyLegal: false);
            $recipients = [...$coordinators, ...$guardians];

            if ($recipients === []) {
                continue;
            }

            $studentName = $identities[$studentId]['fullName'] ?? "Estudiante #{$studentId}";
            $effectivePct = $percentages['termPercentage'] ?? $percentages['annualPercentage'] ?? 0.0;
            $pctFormatted = number_format($effectivePct, 1, ',', '.').' %';

            $this->dispatcher->dispatch(
                category: NotificationCategory::Attendance,
                title: "Alerta de asistencia: {$studentName}",
                body: "La asistencia efectiva de {$studentName} en el lapso {$term} se ubica por debajo del 75 % ({$pctFormatted}).",
                actionUrl: '/asistencia',
                recipients: $recipients,
                sourceType: 'attendance_risk',
                sourceId: $studentId,
                dedupKey: $dedupKey,
            );
        }
    }
}
