<?php

declare(strict_types=1);

namespace AulaX\Notifications\Infrastructure;

use AulaX\AcademicCalendar\Application\Port\TermTransitionHook;
use AulaX\Attendance\Application\Port\AttendanceRecordedHook;
use AulaX\Documents\Application\Port\ReportCardIssuedHook;
use AulaX\Notifications\Application\Hooks\NotifyOnAttendanceRisk;
use AulaX\Notifications\Application\Hooks\NotifyOnReportCardIssued;
use AulaX\Notifications\Application\Hooks\NotifyOnTermTransition;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AttendanceRiskFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Application\Port\DeliveryChannel;
use AulaX\Notifications\Application\Port\InboxDirectory;
use AulaX\Notifications\Application\Port\NotificationPermissions;
use AulaX\Notifications\Domain\AnnouncementRepository;
use AulaX\Notifications\Domain\NotificationPreferencesRepository;
use AulaX\Notifications\Domain\NotificationRepository;
use AulaX\Notifications\Domain\SummonsRepository;
use AulaX\Notifications\Infrastructure\Mail\QueuedEmailDeliveryChannel;
use AulaX\Notifications\Infrastructure\Persistence\EloquentAnnouncementRepository;
use AulaX\Notifications\Infrastructure\Persistence\EloquentInboxDirectory;
use AulaX\Notifications\Infrastructure\Persistence\EloquentNotificationPreferencesRepository;
use AulaX\Notifications\Infrastructure\Persistence\EloquentNotificationRepository;
use AulaX\Notifications\Infrastructure\Persistence\EloquentSummonsRepository;
use AulaX\Tenancy\Application\CurrentTenant;
use Illuminate\Contracts\Config\Repository as Config;
use Illuminate\Support\ServiceProvider;

/**
 * Binds the Notifications module's ports to their adapters (constitution A-07,
 * SPEC-019, ADR 0017).
 */
final class NotificationsServiceProvider extends ServiceProvider
{
    /**
     * @var array<class-string, class-string>
     */
    public array $bindings = [
        NotificationRepository::class => EloquentNotificationRepository::class,
        NotificationPreferencesRepository::class => EloquentNotificationPreferencesRepository::class,
        SummonsRepository::class => EloquentSummonsRepository::class,
        AnnouncementRepository::class => EloquentAnnouncementRepository::class,
        InboxDirectory::class => EloquentInboxDirectory::class,
        NotificationPermissions::class => GateNotificationPermissions::class,
        AudienceDirectory::class => SchoolAudienceDirectory::class,
        AcademicScopeFacts::class => SchoolAcademicScopeFacts::class,
        AttendanceRiskFacts::class => SchoolAttendanceRiskFacts::class,
    ];

    public function register(): void
    {
        $this->app->bind(DeliveryChannel::class, function ($app) {
            /** @var Config $config */
            $config = $app->make(Config::class);
            $url = (string) $config->get('app.url', 'https://localhost');
            $scheme = parse_url($url, PHP_URL_SCHEME) ?: 'https';

            return new QueuedEmailDeliveryChannel(
                $app->make(CurrentTenant::class),
                (string) $config->get('app.domain'),
                $scheme,
            );
        });

        $this->app->tag([NotifyOnTermTransition::class], TermTransitionHook::TAG);
        $this->app->tag([NotifyOnAttendanceRisk::class], AttendanceRecordedHook::TAG);
        $this->app->tag([NotifyOnReportCardIssued::class], ReportCardIssuedHook::TAG);
    }
}
