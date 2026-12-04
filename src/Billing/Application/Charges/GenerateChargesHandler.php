<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Charges;

use AulaX\Billing\Application\DTO\ChargeGenerationResult;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Domain\Charge;
use AulaX\Billing\Domain\ChargeStatus;
use AulaX\Billing\Domain\MoneyUsd;
use AulaX\Billing\Domain\StudentDiscount;
use AulaX\Shared\Application\TransactionManager;
use AulaX\Shared\Domain\BusinessRuleViolation;
use AulaX\Shared\Domain\NotFound;
use DateTimeImmutable;

final readonly class GenerateChargesHandler
{
    public function __construct(
        private BillingAccess $access,
        private FeeConceptRepository $concepts,
        private BillingSchoolContextPort $school,
        private StudentDiscountRepository $discounts,
        private ChargeRepository $charges,
        private TransactionManager $transactions,
    ) {}

    public function __invoke(GenerateChargesCommand $command): ChargeGenerationResult
    {
        $this->access->policyFor($command->actorId)->assertCanManage();

        $concept = $this->concepts->findById($command->conceptId)
            ?? throw new NotFound('Concepto de cobro no encontrado.');

        if (! $concept->active) {
            throw BusinessRuleViolation::onField('concept_id', 'No puedes generar cargos de un concepto desactivado.');
        }

        $periodKey = trim($command->periodKey);

        if ($periodKey === '' || mb_strlen($periodKey) > 40) {
            throw BusinessRuleViolation::onField('period_key', 'Indica un período válido (máximo 40 caracteres).');
        }

        $dueDate = DateTimeImmutable::createFromFormat('!Y-m-d', trim($command->dueDate));

        if ($dueDate === false || $dueDate->format('Y-m-d') !== trim($command->dueDate)) {
            throw BusinessRuleViolation::onField('due_date', 'Indica una fecha de vencimiento válida (AAAA-MM-DD).');
        }

        $enrolled = $this->school->enrolledStudentsInYear($concept->schoolYearId);
        $targetStudentIds = [];

        if ($command->studentId !== null) {
            $student = $this->school->studentSummary($command->studentId, $concept->schoolYearId);

            if ($student === null) {
                throw new NotFound('Estudiante no encontrado.');
            }

            $targetStudentIds = [$command->studentId];
        } else {
            foreach ($enrolled as $student) {
                if ($concept->appliesToStudent($student['level'], $student['gradeCode'])) {
                    $targetStudentIds[] = $student['studentId'];
                }
            }
        }

        if ($targetStudentIds === []) {
            return new ChargeGenerationResult(0, 0, 0);
        }

        $description = ($command->descriptionOverride !== null && trim($command->descriptionOverride) !== '')
            ? trim($command->descriptionOverride)
            : "{$concept->name} — {$periodKey}";

        return $this->transactions->run(function () use ($concept, $periodKey, $dueDate, $description, $targetStudentIds): ChargeGenerationResult {
            $existingIds = array_flip($this->charges->studentIdsWithActiveCharge($concept->id ?? 0, $periodKey, $targetStudentIds));
            $toIssueIds = array_values(array_filter($targetStudentIds, fn (int $id) => ! isset($existingIds[$id])));
            $skipped = count($targetStudentIds) - count($toIssueIds);

            if ($toIssueIds === []) {
                return new ChargeGenerationResult(0, $skipped, 0);
            }

            $discountsByStudent = $this->discounts->activeForStudentsInYear($concept->schoolYearId, $toIssueIds);
            $newCharges = [];
            $waived = 0;

            foreach ($toIssueIds as $studentId) {
                $discountUsd = $this->computeBestDiscount($concept->amountUsd, $concept->id ?? 0, $discountsByStudent[$studentId] ?? []);
                $charge = Charge::issue(
                    schoolYearId: $concept->schoolYearId,
                    studentId: $studentId,
                    conceptId: $concept->id ?? 0,
                    periodKey: $periodKey,
                    description: $description,
                    dueDate: $dueDate,
                    baseAmount: $concept->amountUsd,
                    discountAmount: $discountUsd,
                );

                if ($charge->status === ChargeStatus::Waived) {
                    $waived++;
                }

                $newCharges[] = $charge;
            }

            $this->charges->saveMany($newCharges);

            return new ChargeGenerationResult(count($newCharges), $skipped, $waived);
        });
    }

    /**
     * Applies applicable scholarships cumulatively up to the base amount (never negative).
     *
     * @param  list<StudentDiscount>  $discounts
     */
    private function computeBestDiscount(MoneyUsd $base, int $conceptId, array $discounts): MoneyUsd
    {
        $totalDiscount = 0;

        foreach ($discounts as $discount) {
            if (! $discount->appliesToConcept($conceptId)) {
                continue;
            }

            $totalDiscount += $discount->discountFor($base)->cents;
        }

        return MoneyUsd::fromCents(min($base->cents, $totalDiscount));
    }
}
