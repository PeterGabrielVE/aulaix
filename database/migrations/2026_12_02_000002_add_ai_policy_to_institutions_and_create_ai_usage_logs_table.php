<?php

use AulaX\Tenancy\Infrastructure\Persistence\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-021 (ADR 0018): institution AI policy columns on institutions
 * (platform-governed, matching ADR 0010) and metadata-only ai_usage_logs table
 * protected by PostgreSQL Row Level Security (S-01, AIA-R02, AIA-R08.2).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('institutions', function (Blueprint $table) {
            $table->boolean('ai_enabled')->default(true);
            $table->unsignedInteger('ai_monthly_quota')->default(500);
        });

        DB::statement('ALTER TABLE institutions ADD CONSTRAINT institutions_ai_monthly_quota_range CHECK (ai_monthly_quota >= 0 AND ai_monthly_quota <= 100000)');

        Schema::create('ai_usage_logs', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('account_id')->constrained('users')->restrictOnDelete();
            $table->string('feature', 40);
            $table->char('period_month', 7);
            $table->string('status', 16);
            $table->string('provider', 40);
            $table->string('model', 80)->nullable();
            $table->unsignedInteger('input_tokens')->default(0);
            $table->unsignedInteger('output_tokens')->default(0);
            $table->unsignedInteger('latency_ms')->default(0);
            $table->timestamp('created_at');

            $table->index(['institution_id', 'period_month', 'status'], 'ai_usage_logs_quota_idx');
            $table->index(['institution_id', 'period_month', 'feature'], 'ai_usage_logs_feature_idx');
            $table->index(['institution_id', 'created_at'], 'ai_usage_logs_created_idx');
        });

        DB::statement("ALTER TABLE ai_usage_logs ADD CONSTRAINT ai_usage_logs_feature_known CHECK (feature IN ('descriptive_report', 'evaluation_plan', 'announcement_draft', 'summons_draft', 'section_risk_summary'))");
        DB::statement("ALTER TABLE ai_usage_logs ADD CONSTRAINT ai_usage_logs_status_known CHECK (status IN ('completed', 'failed', 'blocked'))");
        DB::statement("ALTER TABLE ai_usage_logs ADD CONSTRAINT ai_usage_logs_period_month_format CHECK (period_month ~ '^[0-9]{4}-[0-9]{2}$')");

        RowLevelSecurity::enable('ai_usage_logs');
    }

    public function down(): void
    {
        Schema::dropIfExists('ai_usage_logs');

        DB::statement('ALTER TABLE institutions DROP CONSTRAINT IF EXISTS institutions_ai_monthly_quota_range');

        Schema::table('institutions', function (Blueprint $table) {
            $table->dropColumn(['ai_enabled', 'ai_monthly_quota']);
        });
    }
};
