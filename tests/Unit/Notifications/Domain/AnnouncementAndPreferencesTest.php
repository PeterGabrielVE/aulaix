<?php

declare(strict_types=1);

use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\NotificationCategory;
use AulaX\Notifications\Domain\NotificationPreferences;
use AulaX\Shared\Domain\BusinessRuleViolation;

test('validates announcement audiences and email preference rules by category', function () {
    $now = new DateTimeImmutable('2026-12-01 09:00:00');

    expect(fn () => AnnouncementAudience::of('level', 'guardians', null))->toThrow(BusinessRuleViolation::class);
    expect(fn () => AnnouncementAudience::of('grade', 'guardians', null, null))->toThrow(BusinessRuleViolation::class);
    expect(fn () => AnnouncementAudience::of('section', 'both', null, null, null))->toThrow(BusinessRuleViolation::class);
    expect(fn () => AnnouncementAudience::of('institution', 'invalid'))->toThrow(BusinessRuleViolation::class);

    $audience = AnnouncementAudience::of('institution', 'both');
    $announcement = Announcement::create(1, 'Reunión general', 'Asistencia obligatoria el viernes.', $audience, 120, 95, $now);
    expect($announcement->title)->toBe('Reunión general')
        ->and($announcement->recipientCount)->toBe(120)
        ->and($announcement->accountRecipientCount)->toBe(95);

    expect(fn () => Announcement::create(1, '', 'Cuerpo', $audience, 1, 1, $now))->toThrow(BusinessRuleViolation::class);
    expect(fn () => Announcement::create(1, 'Título', str_repeat('x', 2001), $audience, 1, 1, $now))->toThrow(BusinessRuleViolation::class);

    // Preferences: defaults allow everything; disabling announcements/academic keeps summons enabled.
    $defaults = NotificationPreferences::defaultsFor(10);
    expect($defaults->allowsEmailFor(NotificationCategory::Announcement))->toBeTrue()
        ->and($defaults->allowsEmailFor(NotificationCategory::Calendar))->toBeTrue()
        ->and($defaults->allowsEmailFor(NotificationCategory::Summons))->toBeTrue();

    $muted = $defaults->withEmailSettings(emailAnnouncements: false, emailAcademic: false);
    expect($muted->allowsEmailFor(NotificationCategory::Announcement))->toBeFalse()
        ->and($muted->allowsEmailFor(NotificationCategory::Calendar))->toBeFalse()
        ->and($muted->allowsEmailFor(NotificationCategory::Attendance))->toBeFalse()
        ->and($muted->allowsEmailFor(NotificationCategory::ReportCard))->toBeFalse()
        ->and($muted->allowsEmailFor(NotificationCategory::Summons))->toBeTrue();
});
