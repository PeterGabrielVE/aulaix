<?php

declare(strict_types=1);

namespace Tests\Fixtures\GuardianPortal;

use AulaX\GuardianPortal\Application\DownloadStudentDocument\PortalPdfDownload;
use AulaX\GuardianPortal\Application\Port\AcademicProgressPort;
use AulaX\GuardianPortal\Application\Port\AttendancePortalPort;
use AulaX\GuardianPortal\Application\Port\EnrollmentHistoryPort;
use AulaX\GuardianPortal\Application\Port\GuardianIdentityPort;
use AulaX\GuardianPortal\Application\Port\StudentSummonsPort;
use AulaX\GuardianPortal\Application\Port\ValidDocumentsPort;
use AulaX\Shared\Domain\AuthorizationDenied;
use AulaX\Shared\Domain\NotFound;

final class FakeGuardianPortalWorld implements AcademicProgressPort, AttendancePortalPort, EnrollmentHistoryPort, GuardianIdentityPort, StudentSummonsPort, ValidDocumentsPort
{
    public ?int $activeYearId = 2;

    /** @var array<int, list<int>> accountId => studentIds */
    public array $links = [];

    /** @var array<int, array<string, mixed>> studentId => profile */
    public array $profiles = [];

    /** @var array<int, list<array<string, mixed>>> accountId => corrections */
    public array $corrections = [];

    /** @var array<int, list<array{id: int, name: string, status: string, startsOn: string, termStatuses: array<int, string>}>> studentId => years */
    public array $enrolledYears = [];

    /** @var array<string, array{sectionId: int, gradeCode: string, gradeName: string, level: string, letter: string, sectionLabel: string}> "yearId:studentId" => placement */
    public array $placements = [];

    /** @var array<string, array<string, mixed>> "studentId:yearId" => progress */
    public array $progress = [];

    /** @var array<string, array<string, mixed>> "studentId:yearId" => attendance */
    public array $attendance = [];

    /** @var array<int, bool> studentId => isAtRisk */
    public array $riskFlags = [];

    /** @var array<int, list<array<string, mixed>>> studentId => valid docs */
    public array $documents = [];

    /** @var array<string, PortalPdfDownload> "studentId:docId" => download */
    public array $pdfs = [];

    /** @var array<int, list<array<string, mixed>>> studentId => summons */
    public array $summons = [];

    public function representedStudents(int $accountId): array
    {
        if (! array_key_exists($accountId, $this->links)) {
            throw new AuthorizationDenied('No eres representante en este plantel.');
        }

        return array_map(function (int $studentId): array {
            $p = $this->profiles[$studentId];

            return [
                'id' => $p['id'],
                'fullName' => "{$p['givenNames']} {$p['familyNames']}",
                'identification' => $p['identification'],
                'status' => $p['status'],
            ];
        }, $this->links[$accountId]);
    }

    public function representedStudentProfile(int $accountId, int $studentId): array
    {
        if (! in_array($studentId, $this->links[$accountId] ?? [], true)) {
            throw new AuthorizationDenied('No tienes permiso para ver este estudiante.');
        }

        return $this->profiles[$studentId];
    }

    public function correctionsOf(int $accountId): array
    {
        return $this->corrections[$accountId] ?? [];
    }

    public function activeSchoolYearId(): ?int
    {
        return $this->activeYearId;
    }

    public function currentPlacementsForStudents(int $schoolYearId, array $studentIds): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            if (isset($this->placements["{$schoolYearId}:{$id}"])) {
                $result[$id] = $this->placements["{$schoolYearId}:{$id}"];
            }
        }

        return $result;
    }

    public function enrolledYearsOf(int $studentId): array
    {
        return $this->enrolledYears[$studentId] ?? [];
    }

    public function placementInYear(int $schoolYearId, int $studentId): ?array
    {
        return $this->placements["{$schoolYearId}:{$studentId}"] ?? null;
    }

    public function progressForStudent(int $studentId, int $schoolYearId, int $sectionId): ?array
    {
        return $this->progress["{$studentId}:{$schoolYearId}"] ?? null;
    }

    public function attendanceForStudent(int $studentId, int $schoolYearId, string $level): array
    {
        return $this->attendance["{$studentId}:{$schoolYearId}"] ?? [
            'terms' => [],
            'annual' => ['total' => 0, 'present' => 0, 'late' => 0, 'absent' => 0, 'justified' => 0, 'percentage' => null, 'isAtRisk' => false],
            'bySubject' => [],
            'atRisk' => false,
            'recentIncidents' => [],
        ];
    }

    public function riskFlagsForStudents(array $studentIds, int $schoolYearId): array
    {
        $result = [];

        foreach ($studentIds as $id) {
            $result[$id] = $this->riskFlags[$id] ?? false;
        }

        return $result;
    }

    public function validCountsForStudents(array $studentIds, ?int $schoolYearId): array
    {
        $counts = [];

        foreach ($studentIds as $id) {
            $counts[$id] = count($this->validDocumentsForStudent($id, $schoolYearId));
        }

        return $counts;
    }

    public function validDocumentsForStudent(int $studentId, ?int $schoolYearId): array
    {
        return array_values(array_filter(
            $this->documents[$studentId] ?? [],
            fn (array $doc) => $schoolYearId === null || $doc['schoolYearId'] === null || $doc['schoolYearId'] === $schoolYearId,
        ));
    }

    public function downloadValidDocument(int $studentId, int $documentId): PortalPdfDownload
    {
        return $this->pdfs["{$studentId}:{$documentId}"] ?? throw new NotFound('No se encontró el documento solicitado.');
    }

    public function pendingCountsForStudents(array $studentIds): array
    {
        $counts = [];

        foreach ($studentIds as $id) {
            $counts[$id] = count(array_filter($this->summons[$id] ?? [], fn (array $s) => $s['status'] === 'pending'));
        }

        return $counts;
    }

    public function summonsForStudent(int $studentId): array
    {
        return $this->summons[$studentId] ?? [];
    }
}
