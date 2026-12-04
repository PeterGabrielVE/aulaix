<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Port;

/**
 * Composes read-only institution, calendar, enrollment and student-guardian facts
 * from upstream Application queries (A-06, ADR 0019).
 */
interface BillingSchoolContextPort
{
    /**
     * @return array{name: string, rif: ?string, address: ?string, logoDataUri: ?string}
     */
    public function institutionBranding(): array;

    /**
     * @return list<array{id: int, name: string, status: string}>
     */
    public function schoolYears(): array;

    public function activeSchoolYearId(): ?int;

    /**
     * Active enrolled students for a school year with their level, grade and section label.
     *
     * @return list<array{studentId: int, fullName: string, identification: string, level: string, gradeCode: string, gradeName: string, sectionId: int, sectionLabel: string}>
     */
    public function enrolledStudentsInYear(int $schoolYearId): array;

    /**
     * @return ?array{studentId: int, fullName: string, identification: string, level: ?string, gradeCode: ?string, gradeName: ?string, sectionLabel: ?string}
     */
    public function studentSummary(int $studentId, ?int $schoolYearId = null): ?array;

    public function isGuardianOfStudent(int $guardianAccountId, int $studentId): bool;

    /**
     * Linked guardians of a student for billing notifications (accountId + email + name).
     *
     * @return list<array{accountId: ?int, email: ?string, name: string}>
     */
    public function guardiansOfStudent(int $studentId): array;
}

