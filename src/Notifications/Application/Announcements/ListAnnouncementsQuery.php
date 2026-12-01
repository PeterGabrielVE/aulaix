<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Announcements;

use AulaX\Notifications\Application\NotificationAccess;
use AulaX\Notifications\Application\Port\AcademicScopeFacts;
use AulaX\Notifications\Application\Port\AudienceDirectory;
use AulaX\Notifications\Application\Port\InboxDirectory;
use AulaX\Notifications\Domain\Announcement;
use AulaX\Notifications\Domain\AnnouncementAudience;
use AulaX\Notifications\Domain\AnnouncementRepository;

/**
 * Lists sent immutable announcements within the actor's scope along with
 * recipient and read counts (SPEC-019 NOT-R06.2, R06.3, NOT-NF02).
 */
final readonly class ListAnnouncementsQuery
{
    public function __construct(
        private AnnouncementRepository $announcements,
        private InboxDirectory $inbox,
        private AcademicScopeFacts $academic,
        private AudienceDirectory $audience,
        private NotificationAccess $access,
    ) {}

    public function __invoke(): AnnouncementsListView
    {
        $actor = $this->access->resolveActor();
        $this->access->ensureCanViewAnnouncements($actor);

        $allSections = $this->academic->activeYearSections();
        $isRestrictedCoordinator = $actor->isCoordinator && ! $actor->isInstitutionWide;

        $allowedSections = $isRestrictedCoordinator
            ? array_values(array_filter(
                $allSections,
                fn (array $s) => $actor->coordinatesGrade($s['gradeCode']),
            ))
            : $allSections;

        $allowedGradesMap = [];

        foreach ($allowedSections as $section) {
            $allowedGradesMap[$section['gradeCode']] = [
                'code' => $section['gradeCode'],
                'name' => $section['gradeName'],
                'level' => $section['level'],
            ];
        }

        if ($isRestrictedCoordinator) {
            $allowedSectionIds = array_map(fn (array $s) => $s['id'], $allowedSections);
            $items = $this->announcements->listFiltered(
                gradeCodes: $actor->coordinatedGrades,
                sectionIds: $allowedSectionIds,
            );
        } else {
            $items = $this->announcements->listFiltered();
        }

        $ids = array_values(array_filter(array_map(fn (Announcement $a) => $a->id?->value, $items)));
        $authorIds = array_values(array_unique(array_map(fn (Announcement $a) => $a->authorAccountId, $items)));

        $readCounts = $ids !== [] ? $this->inbox->readCountsForAnnouncements($ids) : [];
        $authors = $this->audience->staffByAccountIds($authorIds);

        $sectionsById = [];
        $gradesByCode = [];

        foreach ($allSections as $section) {
            $sectionsById[$section['id']] = "{$section['gradeName']} «{$section['letter']}»";
            $gradesByCode[$section['gradeCode']] = $section['gradeName'];
        }

        $rows = array_map(function (Announcement $a) use ($readCounts, $authors, $sectionsById, $gradesByCode): array {
            $id = (int) $a->id?->value;

            return [
                'id' => $id,
                'title' => $a->title,
                'body' => $a->body,
                'authorAccountId' => $a->authorAccountId,
                'authorName' => $authors[$a->authorAccountId]['name'] ?? "Usuario #{$a->authorAccountId}",
                'audienceType' => $a->audience->type,
                'audienceLevel' => $a->audience->level,
                'audienceGrade' => $a->audience->grade,
                'audienceSectionId' => $a->audience->sectionId,
                'audienceLabel' => self::audienceLabel($a->audience, $sectionsById, $gradesByCode),
                'targetRoles' => $a->audience->targetRoles,
                'recipientCount' => $a->recipientCount,
                'accountRecipientCount' => $a->accountRecipientCount,
                'readCount' => $readCounts[$id] ?? 0,
                'sentAt' => $a->sentAt->format('c'),
            ];
        }, $items);

        return new AnnouncementsListView(
            items: $rows,
            canTargetInstitutionWide: ! $isRestrictedCoordinator,
            allowedGrades: array_values($allowedGradesMap),
            allowedSections: $allowedSections,
        );
    }

    /**
     * @param  array<int, string>  $sectionsById
     * @param  array<string, string>  $gradesByCode
     */
    private static function audienceLabel(AnnouncementAudience $audience, array $sectionsById, array $gradesByCode): string
    {
        return match ($audience->type) {
            AnnouncementAudience::TYPE_INSTITUTION => 'Todo el plantel',
            AnnouncementAudience::TYPE_LEVEL => match ($audience->level) {
                'inicial' => 'Educación Inicial',
                'primaria' => 'Educación Primaria',
                'media_general' => 'Educación Media General',
                default => (string) $audience->level,
            },
            AnnouncementAudience::TYPE_GRADE => $gradesByCode[$audience->grade ?? ''] ?? (string) $audience->grade,
            AnnouncementAudience::TYPE_SECTION => $sectionsById[$audience->sectionId ?? 0] ?? "Sección #{$audience->sectionId}",
            default => $audience->type,
        };
    }
}
