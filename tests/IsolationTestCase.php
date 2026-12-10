<?php

namespace Tests;

use Illuminate\Foundation\Testing\RefreshDatabaseState;
use Illuminate\Support\Facades\DB;

/**
 * SPEC-015: tests of the database isolation between units of work. They
 * run without the transaction RefreshDatabase wraps every other test in,
 * which would hide exactly the leaks they look for: what they write is
 * really committed, and removed again afterwards. The audit log is
 * immutable, so they must not write to it.
 */
abstract class IsolationTestCase extends TestCase
{
    /**
     * Tenant tables these tests write, children first.
     *
     * @var list<string>
     */
    private const TENANT_TABLES = ['billing_receipts', 'billing_payment_allocations', 'billing_payments', 'billing_charges', 'billing_student_discounts', 'billing_fee_concepts', 'billing_settings', 'ai_usage_logs', 'notifications', 'notification_preferences', 'summons', 'announcements', 'attendance_records', 'attendance_sessions', 'issued_documents', 'student_marks', 'enrollments', 'sections', 'student_withdrawals', 'guardianships', 'students', 'guardians', 'terms', 'school_years', 'institution_memberships'];

    private int $lastInstitutionBefore = 0;

    private int $lastAccountBefore = 0;

    private int $lastOperatorBefore = 0;

    protected function setUp(): void
    {
        parent::setUp();

        if (! RefreshDatabaseState::$migrated) {
            $this->artisan('migrate:fresh');
            RefreshDatabaseState::$migrated = true;
        }

        $this->lastInstitutionBefore = (int) DB::table('institutions')->max('id');
        $this->lastAccountBefore = (int) DB::table('users')->max('id');
        $this->lastOperatorBefore = (int) DB::table('platform_operators')->max('id');
    }

    protected function tearDown(): void
    {
        // A test that failed half way may leave a transaction open.
        if (DB::transactionLevel() > 0) {
            DB::rollBack(0);
        }

        $created = DB::table('institutions')->where('id', '>', $this->lastInstitutionBefore)->orderByDesc('id')->pluck('id');

        foreach ($created as $institutionId) {
            DB::transaction(function () use ($institutionId) {
                DB::select("select set_config('app.current_institution_id', ?, true)", [(string) $institutionId]);

                foreach (self::TENANT_TABLES as $table) {
                    DB::table($table)->delete();
                }
            });
        }

        // Delete newest institutions first so ON DELETE CASCADE removes child
        // transfer_requests before their origin institution is deleted.
        foreach ($created as $institutionId) {
            DB::table('institutions')->where('id', $institutionId)->delete();
        }
        DB::table('users')->where('id', '>', $this->lastAccountBefore)->delete();
        DB::table('platform_operators')->where('id', '>', $this->lastOperatorBefore)->delete();

        parent::tearDown();
    }
}
