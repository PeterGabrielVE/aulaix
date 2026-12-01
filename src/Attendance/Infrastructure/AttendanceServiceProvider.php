<?php

declare(strict_types=1);

namespace AulaX\Attendance\Infrastructure;

use AulaX\Attendance\Application\AttendanceRecordedHooks;
use AulaX\Attendance\Application\Port\AttendancePermissions;
use AulaX\Attendance\Application\Port\AttendanceRecordedHook;
use AulaX\Attendance\Application\Port\AttendanceSummaryDirectory;
use AulaX\Attendance\Application\Port\CalendarFacts;
use AulaX\Attendance\Application\Port\RosterFacts;
use AulaX\Attendance\Application\Port\StructureFacts;
use AulaX\Attendance\Application\Port\StudentFacts;
use AulaX\Attendance\Application\Port\SubjectFacts;
use AulaX\Attendance\Domain\AttendanceSessionRepository;
use AulaX\Attendance\Infrastructure\Persistence\EloquentAttendanceSessionRepository;
use AulaX\Attendance\Infrastructure\Persistence\EloquentAttendanceSummaryDirectory;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the Attendance module's ports to their adapters (constitution A-07,
 * SPEC-018, ADR 0016).
 */
final class AttendanceServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        AttendanceSessionRepository::class => EloquentAttendanceSessionRepository::class,
        AttendanceSummaryDirectory::class => EloquentAttendanceSummaryDirectory::class,
        AttendancePermissions::class => GateAttendancePermissions::class,
        CalendarFacts::class => CalendarAttendanceFacts::class,
        StructureFacts::class => StructureAttendanceFacts::class,
        RosterFacts::class => EnrollmentAttendanceFacts::class,
        StudentFacts::class => StudentAttendanceFacts::class,
        SubjectFacts::class => CatalogSubjectFacts::class,
    ];

    public function register(): void
    {
        $this->app->bind(
            AttendanceRecordedHooks::class,
            fn ($app) => new AttendanceRecordedHooks($app->tagged(AttendanceRecordedHook::TAG)),
        );
    }
}
