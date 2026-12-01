<?php

use AulaX\Tenancy\Infrastructure\Persistence\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-019 (ADR 0017): inbox notifications (with bulk insert and indexed 7-day
 * dedup_key cooldown), user email preferences, guardian summons and immutable
 * institution announcements, all with Row Level Security (S-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('notifications', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('recipient_account_id')->constrained('users')->restrictOnDelete();
            $table->string('category', 24);
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->string('action_url', 255)->nullable();
            $table->string('source_type', 40)->nullable();
            $table->unsignedBigInteger('source_id')->nullable();
            $table->string('dedup_key', 120)->nullable();
            $table->timestamp('read_at')->nullable();
            $table->timestamps();

            $table->index(
                ['institution_id', 'recipient_account_id', 'read_at', 'created_at'],
                'notifications_recipient_inbox_idx',
            );
            $table->index(
                ['institution_id', 'source_type', 'source_id', 'read_at'],
                'notifications_source_reads_idx',
            );
            $table->index(
                ['institution_id', 'dedup_key', 'created_at'],
                'notifications_dedup_cooldown_idx',
            );
        });

        DB::statement("ALTER TABLE notifications ADD CONSTRAINT notifications_category_known CHECK (category IN ('calendar', 'attendance', 'report_card', 'summons', 'announcement'))");
        RowLevelSecurity::enable('notifications');

        Schema::create('notification_preferences', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('account_id')->constrained('users')->restrictOnDelete();
            $table->boolean('email_announcements')->default(true);
            $table->boolean('email_academic')->default(true);
            $table->timestamps();

            $table->unique(['institution_id', 'account_id'], 'notification_preferences_institution_account_unique');
        });

        RowLevelSecurity::enable('notification_preferences');

        Schema::create('summons', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->foreignId('school_year_id')->constrained()->restrictOnDelete();
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->string('grade_code', 40);
            $table->foreignId('created_by')->constrained('users')->restrictOnDelete();
            $table->timestamp('scheduled_at');
            $table->string('location', 150);
            $table->string('reason_category', 24);
            $table->string('detail', 500);
            $table->string('status', 20);
            $table->timestamp('reschedule_requested_at')->nullable();
            $table->string('reschedule_request_note', 300)->nullable();
            $table->unsignedBigInteger('reschedule_requested_by')->nullable();
            $table->timestamp('confirmed_at')->nullable();
            $table->unsignedBigInteger('confirmed_by')->nullable();
            $table->timestamp('closed_at')->nullable();
            $table->unsignedBigInteger('closed_by')->nullable();
            $table->string('outcome_notes', 1000)->nullable();
            $table->string('cancel_reason', 300)->nullable();
            $table->timestamps();

            $table->index(['institution_id', 'student_id', 'scheduled_at'], 'summons_student_idx');
            $table->index(['institution_id', 'status', 'scheduled_at'], 'summons_status_idx');
            $table->index(['institution_id', 'grade_code', 'scheduled_at'], 'summons_grade_idx');
        });

        DB::statement("ALTER TABLE summons ADD CONSTRAINT summons_reason_known CHECK (reason_category IN ('academic', 'attendance', 'conduct', 'administrative', 'other'))");
        DB::statement("ALTER TABLE summons ADD CONSTRAINT summons_status_known CHECK (status IN ('pending', 'confirmed', 'attended', 'no_show', 'cancelled'))");
        DB::statement("ALTER TABLE summons ADD CONSTRAINT summons_cancel_requires_reason CHECK (status <> 'cancelled' OR (cancel_reason IS NOT NULL AND char_length(btrim(cancel_reason)) > 0))");
        RowLevelSecurity::enable('summons');

        Schema::create('announcements', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('author_account_id')->constrained('users')->restrictOnDelete();
            $table->string('title', 150);
            $table->string('body', 2000);
            $table->string('audience_type', 20);
            $table->string('audience_level', 40)->nullable();
            $table->string('audience_grade', 40)->nullable();
            $table->unsignedBigInteger('audience_section_id')->nullable();
            $table->string('target_roles', 20);
            $table->unsignedInteger('recipient_count')->default(0);
            $table->unsignedInteger('account_recipient_count')->default(0);
            $table->timestamp('sent_at');
            $table->timestamps();

            $table->index(['institution_id', 'sent_at'], 'announcements_sent_at_idx');
        });

        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_audience_known CHECK (audience_type IN ('institution', 'level', 'grade', 'section'))");
        DB::statement("ALTER TABLE announcements ADD CONSTRAINT announcements_target_roles_known CHECK (target_roles IN ('guardians', 'teachers', 'both'))");
        RowLevelSecurity::enable('announcements');
    }

    public function down(): void
    {
        Schema::dropIfExists('announcements');
        Schema::dropIfExists('summons');
        Schema::dropIfExists('notification_preferences');
        Schema::dropIfExists('notifications');
    }
};
