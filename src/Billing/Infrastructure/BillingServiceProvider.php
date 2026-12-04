<?php

declare(strict_types=1);

namespace AulaX\Billing\Infrastructure;

use AulaX\Billing\Application\Port\BillingAccess;
use AulaX\Billing\Application\Port\BillingFileStorage;
use AulaX\Billing\Application\Port\BillingNotifierPort;
use AulaX\Billing\Application\Port\BillingSchoolContextPort;
use AulaX\Billing\Application\Port\BillingSettingsRepository;
use AulaX\Billing\Application\Port\ChargeRepository;
use AulaX\Billing\Application\Port\FeeConceptRepository;
use AulaX\Billing\Application\Port\PaymentRepository;
use AulaX\Billing\Application\Port\ReceiptPdfRenderer;
use AulaX\Billing\Application\Port\ReceiptRepository;
use AulaX\Billing\Application\Port\StudentDiscountRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentBillingSettingsRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentChargeRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentFeeConceptRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentPaymentRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentReceiptRepository;
use AulaX\Billing\Infrastructure\Persistence\EloquentStudentDiscountRepository;
use AulaX\Tenancy\Application\CurrentTenant;
use Illuminate\Contracts\View\Factory as ViewFactory;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\ServiceProvider;

final class BillingServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->app->bind(BillingAccess::class, GateBillingAccess::class);
        $this->app->bind(BillingSchoolContextPort::class, SchoolBillingContextAdapter::class);
        $this->app->bind(BillingNotifierPort::class, NotificationsBillingAdapter::class);
        $this->app->bind(BillingSettingsRepository::class, EloquentBillingSettingsRepository::class);
        $this->app->bind(FeeConceptRepository::class, EloquentFeeConceptRepository::class);
        $this->app->bind(StudentDiscountRepository::class, EloquentStudentDiscountRepository::class);
        $this->app->bind(ChargeRepository::class, EloquentChargeRepository::class);
        $this->app->bind(PaymentRepository::class, EloquentPaymentRepository::class);
        $this->app->bind(ReceiptRepository::class, EloquentReceiptRepository::class);

        $this->app->bind(BillingFileStorage::class, fn ($app) => new PrivateDiskBillingFileStorage(
            Storage::disk((string) config('tenancy.files_disk')),
            $app->make(CurrentTenant::class),
        ));

        $this->app->bind(ReceiptPdfRenderer::class, fn ($app) => new DomPdfReceiptRenderer(
            $app->make(ViewFactory::class),
            base_path(),
        ));
    }
}

