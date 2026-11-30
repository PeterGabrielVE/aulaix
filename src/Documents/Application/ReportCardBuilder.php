<?php

declare(strict_types=1);

namespace AulaX\Documents\Application;

use AulaX\Documents\Application\DTO\InstitutionHeaderData;
use AulaX\Documents\Application\DTO\ReportCardData;
use AulaX\Documents\Domain\VerificationCode;
use DateTimeImmutable;

/**
 * Shared report card DTO assembly and naming helpers across term, final and
 * batch report card use cases.
 */
final class ReportCardBuilder
{
    public static function termOrdinal(int $term): string
    {
        return match ($term) {
            1 => '1.er lapso',
            2 => '2.º lapso',
            default => '3.er lapso',
        };
    }

    public static function periodLabel(string $schoolYearName, ?int $term): string
    {
        return $term === null
            ? "{$schoolYearName} · Boleta final"
            : "{$schoolYearName} · ".self::termOrdinal($term);
    }

    public static function title(string $level, ?int $term): string
    {
        if ($level === 'inicial') {
            return $term === null
                ? 'Informe descriptivo final'
                : 'Informe descriptivo — '.self::termOrdinal($term);
        }

        return $term === null
            ? 'Boleta final de calificaciones'
            : 'Boleta de calificaciones — '.self::termOrdinal($term);
    }

    /**
     * @param  array{gradeName: string, level: string, letter: string}  $section
     * @param  array{fullName: string, identification: string}  $student
     * @param  array{
     *     level: string,
     *     subjects: list<array{subject: string, term1: ?string, term2: ?string, term3: ?string, termScore: ?string, finalScore: ?string, revision: ?string, finalAfterRevision: ?string, failed: bool}>,
     *     pendings: list<array{subject: string, originGrade: string, originYear: string, standing: string, score: ?int}>,
     *     primaryMarks: array<string, array{literal: ?string, description: ?string, incomplete: bool}>,
     *     initialReports: array<string, array{description: ?string, incomplete: bool}>
     * }  $snapshot
     * @param  ?array{
     *     terms: array<int, array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}>,
     *     annual: array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}
     * }  $attendanceSummary
     */
    public static function build(
        InstitutionHeaderData $header,
        string $schoolYearName,
        array $section,
        array $student,
        array $snapshot,
        ?int $term,
        ?string $progressionLabel,
        DateTimeImmutable $issuedAt,
        VerificationCode $code,
        string $verificationUrl,
        string $qrDataUri,
        ?array $attendanceSummary = null,
    ): ReportCardData {
        $attendance = self::formatAttendance($attendanceSummary, $term);

        return new ReportCardData(
            header: $header,
            title: self::title($section['level'], $term),
            studentFullName: $student['fullName'],
            studentIdentification: $student['identification'],
            schoolYearName: $schoolYearName,
            gradeName: $section['gradeName'],
            sectionLetter: $section['letter'],
            level: $section['level'],
            term: $term,
            isFinal: $term === null,
            periodLabel: self::periodLabel($schoolYearName, $term),
            issuedAtDisplay: $issuedAt->format('d/m/Y H:i'),
            verificationCodeFormatted: $code->formatted(),
            verificationUrl: $verificationUrl,
            qrDataUri: $qrDataUri,
            subjects: $snapshot['subjects'],
            pendings: $snapshot['pendings'],
            primaryMarks: $snapshot['primaryMarks'],
            initialReports: $snapshot['initialReports'],
            progressionLabel: $term === null ? $progressionLabel : null,
            attendance: $attendance,
        );
    }

    /**
     * Shapes optional attendance summaries for term or final report cards,
     * returning null when no records exist for the issued period (ASI-R07.3).
     *
     * @param  ?array{
     *     terms: array<int, array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}>,
     *     annual: array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}
     * }  $attendanceSummary
     * @return ?array{
     *     term: ?array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float},
     *     terms: array<int, array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}>,
     *     annual: ?array{total: int, present: int, late: int, unjustified: int, justified: int, percentage: ?float}
     * }
     */
    private static function formatAttendance(?array $attendanceSummary, ?int $term): ?array
    {
        if ($attendanceSummary === null) {
            return null;
        }

        if ($term !== null) {
            $termCounts = $attendanceSummary['terms'][$term] ?? null;

            if ($termCounts === null || $termCounts['total'] <= 0) {
                return null;
            }

            return [
                'term' => $termCounts,
                'terms' => [],
                'annual' => null,
            ];
        }

        if ($attendanceSummary['annual']['total'] <= 0) {
            return null;
        }

        return [
            'term' => null,
            'terms' => $attendanceSummary['terms'],
            'annual' => $attendanceSummary['annual'],
        ];
    }

    /**
     * Checks whether a student's non-annulled enrollment in a section was
     * active for the closed term (current enrollment, or withdrawn on/after
     * the term end date: DOC-R01.5, R01.6).
     *
     * @param  array{schoolYearId: int, sectionId: int, startsOn: string, endsOn: ?string, isCurrent: bool}  $enrollment
     */
    public static function isEnrollmentEligibleForTerm(array $enrollment, int $schoolYearId, int $sectionId, ?string $termEndDate): bool
    {
        if ($enrollment['schoolYearId'] !== $schoolYearId || $enrollment['sectionId'] !== $sectionId) {
            return false;
        }

        if ($enrollment['isCurrent']) {
            return true;
        }

        if ($termEndDate === null || $enrollment['endsOn'] === null) {
            return false;
        }

        return $enrollment['startsOn'] <= $termEndDate && $enrollment['endsOn'] >= $termEndDate;
    }

    public static function slugFilename(string $prefix, string $identifier, string $suffix): string
    {
        $cleanId = preg_replace('/[^A-Za-z0-9_-]+/', '-', $identifier) ?: 'documento';
        $cleanSuffix = preg_replace('/[^A-Za-z0-9_-]+/', '-', $suffix) ?: 'pdf';

        return strtolower("{$prefix}-{$cleanId}-{$cleanSuffix}").'.pdf';
    }
}
