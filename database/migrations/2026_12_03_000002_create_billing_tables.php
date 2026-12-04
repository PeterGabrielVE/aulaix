<?php

use AulaX\Tenancy\Infrastructure\Persistence\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-022 (ADR 0019): Billing tables protected by PostgreSQL Row Level Security
 * (S-01, S-02), integer-cent monetary columns (PAG-NF01), partial unique charge
 * index allowing re-issue after voiding, and per-institution receipt numbering.
 */
return new class extends Migration
{
    private const array TABLES_DROP_ORDER = [
        'billing_receipts',
        'billing_payment_allocations',
        'billing_payments',
        'billing_charges',
        'billing_student_discounts',
        'billing_fee_concepts',
        'billing_settings',
    ];

    public function up(): void
    {
        Schema::create('billing_settings', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->bigInteger('exchange_rate_scaled')->nullable();
            $table->timestamp('exchange_rate_updated_at')->nullable();
            $table->text('payment_instructions')->nullable();
            $table->integer('next_receipt_number')->default(1);
            $table->foreignId('updated_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamps();

            $table->unique(['institution_id'], 'billing_settings_institution_unique');
        });
        DB::statement('ALTER TABLE billing_settings ADD CONSTRAINT billing_settings_rate_positive CHECK (exchange_rate_scaled IS NULL OR exchange_rate_scaled > 0)');
        DB::statement('ALTER TABLE billing_settings ADD CONSTRAINT billing_settings_receipt_positive CHECK (next_receipt_number >= 1)');
        RowLevelSecurity::enable('billing_settings');

        Schema::create('billing_fee_concepts', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('school_year_id')->constrained('school_years')->restrictOnDelete();
            $table->string('name', 120);
            $table->string('type', 20);
            $table->bigInteger('amount_usd_cents');
            $table->string('scope_type', 20)->default('all');
            $table->jsonb('scope_values')->default('[]');
            $table->smallInteger('due_day')->nullable();
            $table->boolean('active')->default(true);
            $table->timestamps();

            $table->unique(['institution_id', 'school_year_id', 'name'], 'billing_concepts_year_name_unique');
            $table->index(['institution_id', 'school_year_id', 'active'], 'billing_concepts_year_active_idx');
        });
        DB::statement("ALTER TABLE billing_fee_concepts ADD CONSTRAINT billing_concepts_type_known CHECK (type IN ('inscripcion', 'mensualidad', 'otro'))");
        DB::statement('ALTER TABLE billing_fee_concepts ADD CONSTRAINT billing_concepts_amount_positive CHECK (amount_usd_cents > 0)');
        DB::statement("ALTER TABLE billing_fee_concepts ADD CONSTRAINT billing_concepts_scope_known CHECK (scope_type IN ('all', 'levels', 'grades'))");
        DB::statement('ALTER TABLE billing_fee_concepts ADD CONSTRAINT billing_concepts_due_day_range CHECK (due_day IS NULL OR (due_day >= 1 AND due_day <= 28))');
        RowLevelSecurity::enable('billing_fee_concepts');

        Schema::create('billing_student_discounts', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('school_year_id')->constrained('school_years')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('concept_id')->nullable()->constrained('billing_fee_concepts')->restrictOnDelete();
            $table->string('discount_type', 20);
            $table->bigInteger('value');
            $table->string('reason', 255);
            $table->boolean('active')->default(true);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamps();

            $table->index(['institution_id', 'school_year_id', 'student_id', 'active'], 'billing_discounts_student_year_idx');
        });
        DB::statement("ALTER TABLE billing_student_discounts ADD CONSTRAINT billing_discounts_type_known CHECK (discount_type IN ('percentage', 'fixed_usd'))");
        DB::statement('ALTER TABLE billing_student_discounts ADD CONSTRAINT billing_discounts_value_positive CHECK (value > 0)');
        RowLevelSecurity::enable('billing_student_discounts');

        Schema::create('billing_charges', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('school_year_id')->constrained('school_years')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->foreignId('concept_id')->constrained('billing_fee_concepts')->restrictOnDelete();
            $table->string('period_key', 40);
            $table->string('description', 160);
            $table->date('due_date');
            $table->bigInteger('base_amount_usd_cents');
            $table->bigInteger('discount_amount_usd_cents')->default(0);
            $table->bigInteger('net_amount_usd_cents');
            $table->bigInteger('paid_amount_usd_cents')->default(0);
            $table->string('status', 20);
            $table->timestamp('voided_at')->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'school_year_id', 'status', 'due_date'], 'billing_charges_year_status_due_idx');
            $table->index(['institution_id', 'student_id', 'school_year_id'], 'billing_charges_student_year_idx');
        });
        DB::statement('ALTER TABLE billing_charges ADD CONSTRAINT billing_charges_base_positive CHECK (base_amount_usd_cents > 0)');
        DB::statement('ALTER TABLE billing_charges ADD CONSTRAINT billing_charges_discount_range CHECK (discount_amount_usd_cents >= 0 AND discount_amount_usd_cents <= base_amount_usd_cents)');
        DB::statement('ALTER TABLE billing_charges ADD CONSTRAINT billing_charges_net_nonneg CHECK (net_amount_usd_cents >= 0)');
        DB::statement('ALTER TABLE billing_charges ADD CONSTRAINT billing_charges_paid_range CHECK (paid_amount_usd_cents >= 0 AND paid_amount_usd_cents <= net_amount_usd_cents)');
        DB::statement("ALTER TABLE billing_charges ADD CONSTRAINT billing_charges_status_known CHECK (status IN ('pending', 'partial', 'paid', 'waived', 'voided'))");
        DB::statement("CREATE UNIQUE INDEX billing_charges_active_unique ON billing_charges (institution_id, student_id, concept_id, period_key) WHERE status <> 'voided'");
        RowLevelSecurity::enable('billing_charges');

        Schema::create('billing_payments', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('school_year_id')->constrained('school_years')->restrictOnDelete();
            $table->foreignId('student_id')->constrained('students')->restrictOnDelete();
            $table->string('source', 20);
            $table->string('status', 30);
            $table->string('method', 20);
            $table->string('currency', 3);
            $table->bigInteger('original_amount_cents');
            $table->bigInteger('exchange_rate_scaled')->nullable();
            $table->bigInteger('usd_equivalent_cents');
            $table->string('reference', 120)->nullable();
            $table->date('paid_on');
            $table->string('notes', 500)->nullable();
            $table->string('evidence_path', 255)->nullable();
            $table->string('evidence_mime', 60)->nullable();
            $table->integer('evidence_bytes')->nullable();
            $table->foreignId('submitted_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('reviewed_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('reviewed_at')->nullable();
            $table->string('rejection_reason', 255)->nullable();
            $table->foreignId('voided_by')->nullable()->constrained('users')->nullOnDelete();
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'school_year_id', 'status'], 'billing_payments_year_status_idx');
            $table->index(['institution_id', 'student_id', 'status'], 'billing_payments_student_status_idx');
        });
        DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_source_known CHECK (source IN ('cashier', 'guardian_portal'))");
        DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_status_known CHECK (status IN ('pending_verification', 'approved', 'rejected', 'voided'))");
        DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_method_known CHECK (method IN ('efectivo_usd', 'efectivo_ves', 'transferencia', 'pago_movil', 'zelle', 'punto_venta', 'otro'))");
        DB::statement("ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_currency_known CHECK (currency IN ('USD', 'VES'))");
        DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_amounts_positive CHECK (original_amount_cents > 0 AND usd_equivalent_cents > 0)');
        DB::statement('ALTER TABLE billing_payments ADD CONSTRAINT billing_payments_rate_positive CHECK (exchange_rate_scaled IS NULL OR exchange_rate_scaled > 0)');
        RowLevelSecurity::enable('billing_payments');

        Schema::create('billing_payment_allocations', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('payment_id')->constrained('billing_payments')->restrictOnDelete();
            $table->foreignId('charge_id')->constrained('billing_charges')->restrictOnDelete();
            $table->bigInteger('amount_usd_cents');
            $table->timestamps();

            $table->unique(['institution_id', 'payment_id', 'charge_id'], 'billing_allocations_payment_charge_unique');
            $table->index(['institution_id', 'charge_id'], 'billing_allocations_charge_idx');
        });
        DB::statement('ALTER TABLE billing_payment_allocations ADD CONSTRAINT billing_allocations_amount_positive CHECK (amount_usd_cents > 0)');
        RowLevelSecurity::enable('billing_payment_allocations');

        Schema::create('billing_receipts', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('payment_id')->constrained('billing_payments')->restrictOnDelete();
            $table->integer('receipt_number');
            $table->string('formatted_number', 20);
            $table->string('status', 20)->default('valid');
            $table->string('pdf_path', 255);
            $table->char('pdf_sha256', 64);
            $table->integer('pdf_bytes');
            $table->foreignId('issued_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('issued_at');
            $table->timestamp('voided_at')->nullable();
            $table->string('void_reason', 255)->nullable();
            $table->timestamps();

            $table->unique(['institution_id', 'payment_id'], 'billing_receipts_payment_unique');
            $table->unique(['institution_id', 'receipt_number'], 'billing_receipts_number_unique');
        });
        DB::statement('ALTER TABLE billing_receipts ADD CONSTRAINT billing_receipts_number_positive CHECK (receipt_number >= 1)');
        DB::statement('ALTER TABLE billing_receipts ADD CONSTRAINT billing_receipts_bytes_positive CHECK (pdf_bytes > 0)');
        DB::statement("ALTER TABLE billing_receipts ADD CONSTRAINT billing_receipts_status_known CHECK (status IN ('valid', 'voided'))");
        RowLevelSecurity::enable('billing_receipts');
    }

    public function down(): void
    {
        foreach (self::TABLES_DROP_ORDER as $table) {
            Schema::dropIfExists($table);
        }
    }
};

