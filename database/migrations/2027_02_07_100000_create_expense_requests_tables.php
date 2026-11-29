<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: what a person asks for (an advance before spending, a reimbursement after), its lines (estimated in an advance,
 * actual with their receipt in the proof and in a reimbursement) and each step its managers took. Amounts in whole cents.
 *
 * `required_levels` is frozen when it is asked (the levels of the company, one more above the threshold); `current_level`
 * is the step in progress, from 1: the level an approval of `expense_approvals` is taken at. Plan B hands a step to the
 * next person of the chain at the same level, so a level may have more than one row there, but only one approval. A row of
 * accounting (or of the owner in its place) has no level nor manager: only the user who decided.
 *
 * A line is voided (`voided_at`) when its request is rejected or cancelled: its invoice is free to prove another line, so
 * the UUID of a CFDI is unique among the lines not voided of a company.
 *
 * An advance has at most one reimbursement of what it did not cover (`parent_request_id`, unique).
 *
 * `proof_reminded_at` is when the person was reminded that the proof of their advance is due soon (once); an advance overdue
 * is resolved as returned, deducted from the payroll or taken as income of the person.
 *
 * The checks go one way only (a status needs its dates), never back: a request keeps who had it after it moved on.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('kind', 13);
            $table->string('status', 19);
            $table->text('reason');
            $table->uuid('project_id')->nullable();
            $table->date('starts_on');
            $table->date('ends_on');
            $table->bigInteger('amount_cents');
            $table->smallInteger('required_levels');
            $table->smallInteger('current_level')->default(1);
            $table->uuid('approver_employee_id')->nullable();
            $table->date('step_started_on');
            $table->timestampTz('owner_alerted_at')->nullable();
            $table->bigInteger('released_cents')->nullable();
            $table->timestampTz('released_at')->nullable();
            $table->date('proof_due_on')->nullable();
            $table->bigInteger('returned_cents')->nullable();
            $table->uuid('parent_request_id')->nullable();
            $table->timestampTz('proof_reminded_at')->nullable();
            $table->timestampTz('overdue_at')->nullable();
            $table->string('overdue_resolution', 20)->nullable();
            $table->timestampTz('settled_at')->nullable();
            $table->timestampTz('cancelled_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id']);
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['approver_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['project_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_projects')->restrictOnDelete();
            $table->index(['tenant_id', 'employee_id', 'created_at']);
            $table->index(['tenant_id', 'status']);
            $table->index(['tenant_id', 'approver_employee_id', 'status']);
        });

        Schema::table('expense_requests', function (Blueprint $table) {
            $table->foreign(['parent_request_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_requests')->restrictOnDelete();
        });

        Schema::create('expense_lines', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('phase', 8);
            $table->uuid('category_id');
            $table->bigInteger('amount_cents');
            // What accounting recognized of a receipt accepted up to its cap, the rest the person's; null when it is all of it.
            $table->bigInteger('accepted_cents')->nullable();
            $table->date('spent_on')->nullable();
            $table->text('description')->nullable();
            // Why it went past the policy, in the person's words (asked whenever it does): never to the logs.
            $table->text('overrun_reason')->nullable();
            $table->string('status', 8)->default('pending');
            $table->text('rejection_reason')->nullable();
            $table->boolean('exceeds_policy')->default(false);
            $table->boolean('deductible')->default(false);
            $table->uuid('cfdi_uuid')->nullable();
            $table->string('issuer_rfc', 13)->nullable();
            $table->text('issuer_name')->nullable();
            $table->string('receiver_rfc', 13)->nullable();
            $table->bigInteger('cfdi_total_cents')->nullable();
            $table->string('xml_path')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->string('sat_status', 11)->nullable();
            $table->timestampTz('sat_checked_at')->nullable();
            $table->timestampTz('voided_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['request_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_requests')->restrictOnDelete();
            $table->foreign(['category_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_categories')->restrictOnDelete();
            $table->index(['tenant_id', 'request_id']);
        });

        Schema::create('expense_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->smallInteger('level')->nullable();
            $table->uuid('approver_employee_id')->nullable();
            $table->uuid('decided_by_employee_id')->nullable();
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('decision', 9);
            $table->text('reason')->nullable();
            $table->timestampTz('decided_at');
            $table->timestampsTz();

            $table->foreign(['request_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_requests')->restrictOnDelete();
            $table->foreign(['approver_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['decided_by_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->index(['tenant_id', 'request_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_requests
                ADD CONSTRAINT expense_requests_kind_known CHECK (kind IN ('advance', 'reimbursement')),
                ADD CONSTRAINT expense_requests_status_known CHECK (status IN ('awaiting_manager', 'awaiting_accounting', 'released', 'in_review', 'approved', 'settled', 'rejected', 'cancelled')),
                ADD CONSTRAINT expense_requests_reason_length CHECK (length(btrim(reason)) BETWEEN 5 AND 1000),
                ADD CONSTRAINT expense_requests_ends_after_it_starts CHECK (ends_on >= starts_on),
                ADD CONSTRAINT expense_requests_amount_positive CHECK (amount_cents > 0),
                ADD CONSTRAINT expense_requests_levels_range CHECK (required_levels BETWEEN 1 AND 6),
                ADD CONSTRAINT expense_requests_current_level_range CHECK (current_level BETWEEN 1 AND required_levels),
                ADD CONSTRAINT expense_requests_manager_has_it CHECK (status <> 'awaiting_manager' OR approver_employee_id IS NOT NULL),
                ADD CONSTRAINT expense_requests_released_whole CHECK (status <> 'released' OR (kind = 'advance' AND released_at IS NOT NULL AND released_cents IS NOT NULL AND proof_due_on IS NOT NULL)),
                ADD CONSTRAINT expense_requests_released_positive CHECK (released_cents IS NULL OR released_cents > 0),
                ADD CONSTRAINT expense_requests_returned_not_negative CHECK (returned_cents IS NULL OR returned_cents >= 0),
                ADD CONSTRAINT expense_requests_reimbursement_never_released CHECK (kind <> 'reimbursement' OR (released_at IS NULL AND released_cents IS NULL AND proof_due_on IS NULL AND returned_cents IS NULL AND overdue_at IS NULL)),
                ADD CONSTRAINT expense_requests_parent_of_a_reimbursement CHECK (parent_request_id IS NULL OR kind = 'reimbursement'),
                ADD CONSTRAINT expense_requests_parent_not_itself CHECK (parent_request_id IS NULL OR parent_request_id <> id),
                ADD CONSTRAINT expense_requests_overdue_resolved_after CHECK (overdue_resolution IS NULL OR overdue_at IS NOT NULL),
                ADD CONSTRAINT expense_requests_overdue_resolution_known CHECK (overdue_resolution IS NULL OR overdue_resolution IN ('returned', 'payroll', 'income')),
                ADD CONSTRAINT expense_requests_reminded_of_an_advance CHECK (proof_reminded_at IS NULL OR kind = 'advance'),
                ADD CONSTRAINT expense_requests_settled_when CHECK (status <> 'settled' OR settled_at IS NOT NULL),
                ADD CONSTRAINT expense_requests_cancelled_when CHECK (status <> 'cancelled' OR cancelled_at IS NOT NULL);

            ALTER TABLE expense_lines
                ADD CONSTRAINT expense_lines_phase_known CHECK (phase IN ('estimate', 'actual')),
                ADD CONSTRAINT expense_lines_status_known CHECK (status IN ('pending', 'accepted', 'rejected')),
                ADD CONSTRAINT expense_lines_sat_status_known CHECK (sat_status IS NULL OR sat_status IN ('pending', 'valid', 'cancelled', 'not_found', 'unavailable')),
                ADD CONSTRAINT expense_lines_amount_positive CHECK (amount_cents > 0),
                ADD CONSTRAINT expense_lines_accepted_in_part CHECK (accepted_cents IS NULL OR (status = 'accepted' AND accepted_cents > 0 AND accepted_cents < amount_cents)),
                ADD CONSTRAINT expense_lines_estimate_without_receipt CHECK (phase <> 'estimate' OR (NOT deductible AND cfdi_uuid IS NULL AND xml_path IS NULL AND pdf_path IS NULL AND photo_path IS NULL)),
                ADD CONSTRAINT expense_lines_actual_has_its_day CHECK (phase <> 'actual' OR spent_on IS NOT NULL),
                ADD CONSTRAINT expense_lines_cfdi_whole CHECK (
                    (cfdi_uuid IS NULL) = (issuer_rfc IS NULL) AND (cfdi_uuid IS NULL) = (receiver_rfc IS NULL)
                    AND (cfdi_uuid IS NULL) = (cfdi_total_cents IS NULL) AND (cfdi_uuid IS NULL) = (xml_path IS NULL)
                    AND (cfdi_uuid IS NOT NULL OR sat_status IS NULL)
                ),
                ADD CONSTRAINT expense_lines_within_the_invoice CHECK (cfdi_total_cents IS NULL OR amount_cents <= cfdi_total_cents),
                ADD CONSTRAINT expense_lines_deductible_needs_invoice CHECK (NOT deductible OR cfdi_uuid IS NOT NULL),
                ADD CONSTRAINT expense_lines_sat_checked_after CHECK (sat_checked_at IS NULL OR sat_status IS NOT NULL),
                ADD CONSTRAINT expense_lines_rejection_explained CHECK (status <> 'rejected' OR length(btrim(coalesce(rejection_reason, ''))) > 0),
                ADD CONSTRAINT expense_lines_overrun_reason_length CHECK (overrun_reason IS NULL OR length(btrim(overrun_reason)) BETWEEN 1 AND 500);

            ALTER TABLE expense_approvals
                ADD CONSTRAINT expense_approvals_level_range CHECK (level BETWEEN 1 AND 6),
                ADD CONSTRAINT expense_approvals_decision_known CHECK (decision IN ('approved', 'rejected', 'skipped', 'escalated')),
                ADD CONSTRAINT expense_approvals_one_decider CHECK (decided_by_employee_id IS NULL OR decided_by_user_id IS NULL),
                ADD CONSTRAINT expense_approvals_manager_step_or_accounting CHECK ((level IS NULL) = (approver_employee_id IS NULL)),
                ADD CONSTRAINT expense_approvals_accounting_by_a_user CHECK (approver_employee_id IS NOT NULL OR decided_by_user_id IS NOT NULL),
                ADD CONSTRAINT expense_approvals_rejection_explained CHECK (decision <> 'rejected' OR length(btrim(coalesce(reason, ''))) > 0);

            CREATE UNIQUE INDEX expense_requests_one_shortfall ON expense_requests (parent_request_id) WHERE parent_request_id IS NOT NULL;
            CREATE UNIQUE INDEX expense_lines_cfdi_once ON expense_lines (tenant_id, cfdi_uuid) WHERE cfdi_uuid IS NOT NULL AND voided_at IS NULL;
            CREATE UNIQUE INDEX expense_approvals_one_approval_per_level ON expense_approvals (request_id, level) WHERE decision = 'approved';
        SQL);
    }

    public function down(): void
    {
        foreach (['expense_approvals', 'expense_lines', 'expense_requests'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
