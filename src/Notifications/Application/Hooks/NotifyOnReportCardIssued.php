<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Hooks;

use AulaX\Documents\Application\Port\ReportCardIssuedHook;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;

/**
 * Automatic trigger when a term or final report card is issued (SPEC-019
 * NOT-R02.4, R03.4, R03.5; ADR 0012 / ADR 0017): notifies guardians with a
 * clean message and link — never attaching PDFs or exposing student grades.
 */
final readonly class NotifyOnReportCardIssued implements ReportCardIssuedHook
{
    public function __construct(
        private AudienceDirectory $audience,
        private DispatchNotificationService $dispatcher,
    ) {}

    public function onReportCardIssued(
        int $studentId,
        int $schoolYearId,
        ?int $term,
        string $periodLabel,
    ): void {
        $guardians = $this->audience->guardiansOfStudents([$studentId], onlyLegal: false);

        if ($guardians === []) {
            return;
        }

        $studentName = $this->audience->studentIdentities([$studentId])[$studentId]['fullName'] ?? "Estudiante #{$studentId}";

        $this->dispatcher->dispatch(
            category: NotificationCategory::ReportCard,
            title: "Boleta disponible: {$studentName}",
            body: "Ya está disponible la boleta de {$studentName} correspondiente a {$periodLabel}. Ingresa al plantel para consultarla.",
            actionUrl: '/notificaciones',
            recipients: $guardians,
            sourceType: 'report_card',
            sourceId: $studentId,
        );
    }
}
