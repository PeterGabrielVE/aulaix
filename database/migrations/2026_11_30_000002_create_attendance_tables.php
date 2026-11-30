<?php

use AulaX\Tenancy\Infrastructure\Persistence\RowLevelSecurity;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * SPEC-018 (ADR 0016): attendance sessions (daily per section in Inicial and
 * Primaria; per section and curriculum subject in Media General) and student
 * attendance entries, with partial unique indexes and Row Level Security (S-01).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_sessions', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('school_year_id')->constrained()->restrictOnDelete();
            $table->unsignedSmallInteger('term');
            $table->foreignId('section_id')->constrained()->restrictOnDelete();
            $table->foreignId('subject_id')->nullable()->constrained()->restrictOnDelete();
            $table->date('occurred_on');
            $table->foreignId('recorded_by')->constrained('users')->restrictOnDelete();
            $table->foreignId('updated_by')->constrained('users')->restrictOnDelete();
            $table->string('closed_term_correction_reason', 300)->nullable();
            $table->timestamps();

            $table->index(
                ['institution_id', 'school_year_id', 'term', 'section_id', 'occurred_on'],
                'attendance_sessions_year_term_section_idx',
            );
            $table->index(
                ['institution_id', 'section_id', 'occurred_on'],
                'attendance_sessions_section_date_idx',
            );
        });

        DB::statement('ALTER TABLE attendance_sessions ADD CONSTRAINT attendance_sessions_term_range CHECK (term BETWEEN 1 AND 3)');
        DB::statement('CREATE UNIQUE INDEX attendance_sessions_daily_unique ON attendance_sessions (institution_id, section_id, occurred_on) WHERE subject_id IS NULL');
        DB::statement('CREATE UNIQUE INDEX attendance_sessions_subject_unique ON attendance_sessions (institution_id, section_id, subject_id, occurred_on) WHERE subject_id IS NOT NULL');

        RowLevelSecurity::enable('attendance_sessions');

        Schema::create('attendance_records', function (Blueprint $table) {
            $table->id();
            $table->belongsToInstitution(index: false);
            $table->foreignId('attendance_session_id')->constrained('attendance_sessions')->cascadeOnDelete();
            $table->foreignId('student_id')->constrained()->restrictOnDelete();
            $table->string('status', 16);
            $table->string('note', 300)->nullable();
            $table->foreignId('justified_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestamp('justified_at')->nullable();
            $table->timestamps();

            $table->unique(
                ['institution_id', 'attendance_session_id', 'student_id'],
                'attendance_records_session_student_unique',
            );
            $table->index(
                ['institution_id', 'student_id', 'attendance_session_id'],
                'attendance_records_student_session_idx',
            );
            $table->index(
                ['institution_id', 'attendance_session_id', 'status'],
                'attendance_records_session_status_idx',
            );
        });

        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_status_known CHECK (status IN ('present', 'absent', 'late', 'justified'))");
        DB::statement("ALTER TABLE attendance_records ADD CONSTRAINT attendance_records_justified_requires_note CHECK (status <> 'justified' OR (note IS NOT NULL AND char_length(btrim(note)) > 0))");

        RowLevelSecurity::enable('attendance_records');
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_records');
        Schema::dropIfExists('attendance_sessions');
    }
};
