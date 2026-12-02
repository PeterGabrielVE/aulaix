<?php

declare(strict_types=1);

namespace AulaX\GuardianPortal\Infrastructure;

use AulaX\GuardianPortal\Application\Port\AcademicProgressPort;
use AulaX\GuardianPortal\Application\Port\AttendancePortalPort;
use AulaX\GuardianPortal\Application\Port\EnrollmentHistoryPort;
use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\GuardianPortal\Application\Port\StudentSummonsPort;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;
use Illuminate\Support\ServiceProvider;

/**
 * Binds GuardianPortal's ports to their read-only adapters (constitution A-07,
 * ADR 0009: composite view module with zero tables of its own).
 */
final class GuardianPortalServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        GuardianIdentityPort::class => StudentsGuardianIdentityAdapter::class,
        EnrollmentHistoryPort::class => SchoolEnrollmentHistoryAdapter::class,
        AcademicProgressPort::class => EvaluationProgressAdapter::class,
        AttendancePortalPort::class => AttendancePortalAdapter::class,
        ValidDocumentsPort::class => DocumentsPortalAdapter::class,
        StudentSummonsPort::class => NotificationsSummonsAdapter::class,
    ];
}
