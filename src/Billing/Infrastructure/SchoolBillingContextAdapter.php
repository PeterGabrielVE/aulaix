<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\AcademicCalendar\Application\ListSchoolYears\SchoolYearList;
use AulaX\AcademicCalendar\Application\SchoolYearLookup;
use AulaX\AcademicCalendar\Application\SchoolYearNotFound;
use AulaX\AcademicStructure\Application\Grades\GradesQuery;
use AulaX\AcademicStructure\Application\Grades\GradeView;
use AulaX\AcademicStructure\Application\SectionsOfYear\SectionsOfYearQuery;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Enrollment\Application\Roster\SectionEnrollmentsOnDateQuery;
use AulaX\IdentityAccess\Application\Members\ActiveMembersByRoleQuery;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Students\Application\GuardianContacts\StudentGuardianContactsQuery;
use AulaX\Students\Application\GuardianPortal\GuardianStudentsQuery;
use AulaX\Students\Application\StudentDirectory;
use AulaX\Tenancy\Application\Files\AssetKind;
use AulaX\Tenancy\Application\InstitutionAssets\InstitutionAssetsQuery;
use AulaX\Tenancy\Application\InstitutionSettings\InstitutionProfileQuery;

/**
 * Composes read-only institution, calendar, enrollment and guardian facts
 * strictly through public Application APIs of upstream modules (A-06, ADR 0019).
 */
final readonly class SchoolBillingContextAdapter implements BillingSchoolContextPort
{
    public function __construct(
        private InstitutionProfileQuery $profile,
        private InstitutionAssetsQuery $assets,
        private SchoolYearList $yearList,
        private SchoolYearLookup $yearLookup,
        private SectionsOfYearQuery $sections,
        private GradesQuery $grades,
        private SectionEnrollmentsOnDateQuery $enrollments,
        private StudentDirectory $students,
        private GuardianStudentsQuery $guardianStudents,
        private StudentGuardianContactsQuery $guardianContacts,
        private ActiveMembersByRoleQuery $membersByRole,
    ) {}

    public function institutionBranding(): array
    {
        $info = ($this->profile)();
        $logo = ($this->assets)(AssetKind::Logo);

        return [
            'name' => $info->name,
            'rif' => $info->rif,
            'address' => $info->address ?? $info->location,
            'logoDataUri' => $logo === null ? null : 'data:'.$logo->mimeType.';base64,'.base64_encode($logo->contents),
        ];
    }

    public function schoolYears(): array
    {
        return array_map(fn ($year) => [
            'id' => $year->id,
            'name' => $year->name,
            'status' => $year->status,
        ], $this->yearList->all());
    }

    public function activeSchoolYearId(): ?int
    {
        return $this->yearLookup->activeYear();
    }

    public function enrolledStudentsInYear(int $schoolYearId): array
    {
        try {
            $sectionSummaries = ($this->sections)($schoolYearId);
        } catch (SchoolYearNotFound) {
            return [];
        }

        if ($sectionSummaries === []) {
            return [];
        }

        $gradesByCode = $this->gradesByCode();
        $sectionsById = [];
        $sectionIds = [];

        foreach ($sectionSummaries as $section) {
            $sectionsById[$section->id] = $section;
            $sectionIds[] = $section->id;
        }

        $placements = $this->enrollments->activePlacementsInYear($schoolYearId, $sectionIds);

        if ($placements === []) {
            return [];
        }

        $studentIds = array_keys($placements);
        $enrollables = $this->students->enrollable($studentIds);
        $result = [];

        foreach ($enrollables as $student) {
            $placement = $placements[$student->id] ?? null;

            if ($placement === null) {
                continue;
            }

            $section = $sectionsById[$placement['sectionId']] ?? null;
            $grade = $gradesByCode[$placement['gradeCode']] ?? null;
            $gradeName = $grade?->name ?? $placement['gradeCode'];
            $letter = $section?->letter ?? '';

            $result[] = [
                'studentId' => $student->id,
                'fullName' => $student->fullName,
                'identification' => $student->identification,
                'level' => $placement['level'],
                'gradeCode' => $placement['gradeCode'],
                'gradeName' => $gradeName,
                'sectionId' => $placement['sectionId'],
                'sectionLabel' => $letter !== '' ? "{$gradeName} «{$letter}»" : $gradeName,
            ];
        }

        return $result;
    }

    public function studentSummary(int $studentId, ?int $schoolYearId = null): ?array
    {
        $view = $this->students->student($studentId, includeHealth: false);

        if ($view === null) {
            return null;
        }

        $level = null;
        $gradeCode = null;
        $gradeName = null;
        $sectionLabel = null;

        $yearId = $schoolYearId ?? $this->activeSchoolYearId();

        if ($yearId !== null) {
            $placements = $this->enrollments->currentPlacementsForStudents($yearId, [$studentId]);
            $placement = $placements[$studentId] ?? null;

            if ($placement !== null) {
                $level = $placement['level'];
                $gradeCode = $placement['gradeCode'];
                $grade = $this->gradesByCode()[$gradeCode] ?? null;
                $gradeName = $grade?->name ?? $gradeCode;

                try {
                    foreach (($this->sections)($yearId) as $sec) {
                        if ($sec->id === $placement['sectionId']) {
                            $sectionLabel = "{$gradeName} «{$sec->letter}»";
                            break;
                        }
                    }
                } catch (SchoolYearNotFound) {
                }
            }
        }

        return [
            'studentId' => $view->id,
            'fullName' => trim("{$view->givenNames} {$view->familyNames}"),
            'identification' => $view->identification,
            'level' => $level,
            'gradeCode' => $gradeCode,
            'gradeName' => $gradeName,
            'sectionLabel' => $sectionLabel,
        ];
    }

    public function isGuardianOfStudent(int $guardianAccountId, int $studentId): bool
    {
        try {
            $represented = ($this->guardianStudents)($guardianAccountId);
        } catch (AuthorizationDenied) {
            return false;
        }

        foreach ($represented as $item) {
            if ($item->id === $studentId) {
                return true;
            }
        }

        return false;
    }

    public function guardiansOfStudent(int $studentId): array
    {
        $contacts = $this->guardianContacts->forStudents([$studentId], onlyLegal: false)[$studentId] ?? [];

        if ($contacts === []) {
            return [];
        }

        $missingEmailIds = [];

        foreach ($contacts as $c) {
            if ($c['email'] === null && $c['accountId'] !== null) {
                $missingEmailIds[] = $c['accountId'];
            }
        }

        $accountEmails = [];

        if ($missingEmailIds !== []) {
            foreach ($this->membersByRole->byAccountIds($missingEmailIds) as $member) {
                $accountEmails[$member['accountId']] = $member['email'];
            }
        }

        return array_map(fn (array $contact) => [
            'accountId' => $contact['accountId'],
            'email' => $contact['email'] ?? ($contact['accountId'] !== null ? ($accountEmails[$contact['accountId']] ?? null) : null),
            'name' => $contact['name'],
        ], $contacts);
    }

    /**
     * @return array<string, GradeView>
     */
    private function gradesByCode(): array
    {
        $map = [];

        foreach (($this->grades)() as $grade) {
            $map[$grade->code] = $grade;
        }

        return $map;
    }
}
