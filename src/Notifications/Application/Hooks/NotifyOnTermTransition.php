<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Hooks;

use AulaX\AcademicCalendar\Application\Port\TermTransitionHook;
use AulaX\Notifications\Application\Dispatch\DispatchNotificationService;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Domain\NotificationCategory;

/**
 * Automatic trigger on school term close/reopen (SPEC-019 NOT-R03.1, R03.5;
 * ADR 0012 / ADR 0017): notifies active teachers and coordinators.
 */
final readonly class NotifyOnTermTransition implements TermTransitionHook
{
    public function __construct(
        private AudienceDirectory $audience,
        private DispatchNotificationService $dispatcher,
    ) {}

    public function onTermTransition(int $schoolYearId, string $schoolYearName, int $term, string $action): void
    {
        $recipients = $this->audience->activeStaffByRoles(['Docente', 'Coordinador']);

        if ($recipients === []) {
            return;
        }

        if ($action === 'reopened') {
            $title = "Lapso {$term} reabierto ({$schoolYearName})";
            $body = "Se reabrió el lapso {$term} del año escolar {$schoolYearName}. Ya puedes revisar y actualizar las evaluaciones correspondientes.";
        } else {
            $title = "Lapso {$term} cerrado ({$schoolYearName})";
            $body = "Se cerró el lapso {$term} del año escolar {$schoolYearName}. Las calificaciones y registros de este lapso quedaron bloqueados.";
        }

        $this->dispatcher->dispatch(
            category: NotificationCategory::Calendar,
            title: $title,
            body: $body,
            actionUrl: '/anio-escolar',
            recipients: $recipients,
            sourceType: 'term_transition',
            sourceId: $schoolYearId,
        );
    }
}
