<?php

declare(strict_types=1);

namespace AulaX\Students\Infrastructure\Persistence;

use AulaX\Students\Application\GuardianContacts\StudentGuardianContactsQuery;
use Illuminate\Support\Facades\DB;

final readonly class EloquentStudentGuardianContactsQuery implements StudentGuardianContactsQuery
{
    public function forStudents(array $studentIds, bool $onlyLegal = false): array
    {
        $ids = array_values(array_unique(array_filter($studentIds, fn (int $id) => $id > 0)));

        if ($ids === []) {
            return [];
        }

        $query = DB::table('guardianships')
            ->join('guardians', 'guardians.id', '=', 'guardianships.guardian_id')
            ->whereIn('guardianships.student_id', $ids);

        if ($onlyLegal) {
            $query->where('guardianships.is_legal', true);
        }

        $rows = $query
            ->orderByDesc('guardianships.is_primary')
            ->orderBy('guardianships.id')
            ->get([
                'guardianships.student_id',
                'guardianships.is_legal',
                'guardians.id as guardian_id',
                'guardians.account_id',
                'guardians.given_names',
                'guardians.family_names',
                'guardians.email',
            ]);

        $grouped = [];

        foreach ($rows as $row) {
            $grouped[(int) $row->student_id][] = [
                'guardianId' => (int) $row->guardian_id,
                'accountId' => $row->account_id !== null ? (int) $row->account_id : null,
                'name' => trim("{$row->given_names} {$row->family_names}"),
                'email' => $row->email !== null && trim((string) $row->email) !== '' ? trim((string) $row->email) : null,
                'isLegal' => (bool) $row->is_legal,
            ];
        }

        return $grouped;
    }
}
