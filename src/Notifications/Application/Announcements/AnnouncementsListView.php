<?php

declare(strict_types=1);

namespace AulaX\Notifications\Application\Announcements;

final readonly class AnnouncementsListView
{
    /**
     * @param  list<array{
     *     id: int,
     *     title: string,
     *     body: string,
     *     authorAccountId: int,
     *     authorName: string,
     *     audienceType: string,
     *     audienceLevel: ?string,
     *     audienceGrade: ?string,
     *     audienceSectionId: ?int,
     *     audienceLabel: string,
     *     targetRoles: string,
     *     recipientCount: int,
     *     accountRecipientCount: int,
     *     readCount: int,
     *     sentAt: string
     * }>  $items
     * @param  list<array{code: string, name: string, level: string}>  $allowedGrades
     * @param  list<array{id: int, gradeCode: string, gradeName: string, level: string, letter: string}>  $allowedSections
     */
    public function __construct(
        public array $items,
        public bool $canTargetInstitutionWide,
        public array $allowedGrades,
        public array $allowedSections,
    ) {}
}
