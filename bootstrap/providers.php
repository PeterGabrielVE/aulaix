<?php

use App\Providers\AppServiceProvider;
use AulaX\AcademicCalendar\Infrastructure\AcademicCalendarServiceProvider;
use AulaX\AcademicStructure\Infrastructure\AcademicStructureServiceProvider;
use AulaX\Ai\Infrastructure\AiServiceProvider;
use AulaX\Attendance\Infrastructure\AttendanceServiceProvider;
use AulaX\Audit\Infrastructure\AuditServiceProvider;
use AulaX\Billing\Infrastructure\BillingServiceProvider;
use AulaX\Catalogs\Infrastructure\CatalogsServiceProvider;
use AulaX\Documents\Infrastructure\DocumentsServiceProvider;
use AulaX\Enrollment\Infrastructure\EnrollmentServiceProvider;
use AulaX\Evaluation\Infrastructure\EvaluationServiceProvider;
use AulaX\GuardianPortal\Infrastructure\GuardianPortalServiceProvider;
use AulaX\IdentityAccess\Infrastructure\IdentityAccessServiceProvider;
use AulaX\Notifications\Infrastructure\NotificationsServiceProvider;
use AulaX\Platform\Infrastructure\PlatformServiceProvider;
use AulaX\Shared\Infrastructure\SharedServiceProvider;
use AulaX\Students\Infrastructure\StudentsServiceProvider;
use AulaX\Tenancy\Infrastructure\TenancyServiceProvider;
use AulaX\Workspace\Infrastructure\WorkspaceServiceProvider;

return [
    AppServiceProvider::class,
    SharedServiceProvider::class,
    AiServiceProvider::class,
    CatalogsServiceProvider::class,
    TenancyServiceProvider::class,
    AuditServiceProvider::class,
    IdentityAccessServiceProvider::class,
    AcademicCalendarServiceProvider::class,
    StudentsServiceProvider::class,
    AcademicStructureServiceProvider::class,
    EnrollmentServiceProvider::class,
    EvaluationServiceProvider::class,
    AttendanceServiceProvider::class,
    DocumentsServiceProvider::class,
    NotificationsServiceProvider::class,
    GuardianPortalServiceProvider::class,
    BillingServiceProvider::class,
    WorkspaceServiceProvider::class,
    PlatformServiceProvider::class,
];
