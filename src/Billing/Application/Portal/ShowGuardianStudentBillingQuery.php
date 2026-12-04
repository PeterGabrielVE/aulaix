<?php

declare(strict_types=1);

namespace AulaX\Billing\Application\Portal;

use AulaX\Billing\Application\Dashboard\ShowStudentAccountQuery;
use AulaX\Billing\Application\DTO\StudentAccountView;
use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Shared\Domain\NotFound;

final readonly class ShowGuardianStudentBillingQuery
{
    public function __construct(
        private BillingAccess $access,
        private BillingSchoolContextPort $school,
        private ShowStudentAccountQuery $accountQuery,
    ) {}

    public function __invoke(int $guardianAccountId, int $studentId, ?int $schoolYearId = null): StudentAccountView
    {
        $this->access->policyFor($guardianAccountId)->assertEnabled();

        if (! $this->school->isGuardianOfStudent($guardianAccountId, $studentId)) {
            throw new NotFound('Estudiante no encontrado.');
        }

        return $this->accountQuery->buildAccountView($studentId, $schoolYearId, canManage: false);
    }
}

