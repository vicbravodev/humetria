<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: the caps of the company by scope (diseño §5.5), as in Vacaciones: one policy for the whole company and others for
 * a staff group or a job grade; the most specific wins. Each holds an optional cap per line for each category and an
 * optional cap for an expense without invoice and for all of a request without invoice, in whole cents, and whether a receipt over its cap may be accepted for the cap.
 * One policy per target.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_policies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->string('scope', 11);
            $table->string('staff_group', 9)->nullable();
            $table->uuid('job_grade_id')->nullable();
            $table->bigInteger('no_invoice_cap_cents')->nullable();
            // What a request may add up without invoice (C-17): passing it marks the line, never refuses it.
            $table->bigInteger('no_invoice_request_cap_cents')->nullable();
            // A receipt over its cap may be accepted for the cap, the rest the person's (decided by Victor): on unless turned off.
            $table->boolean('accept_up_to_cap')->default(true);
            $table->timestampsTz();

            $table->foreign(['job_grade_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('job_grades')->restrictOnDelete();
            $table->unique(['id', 'tenant_id']);
        });

        Schema::create('expense_policy_caps', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('policy_id');
            $table->uuid('category_id');
            $table->bigInteger('max_cents');
            $table->timestampsTz();

            $table->foreign(['policy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_policies')->restrictOnDelete();
            $table->foreign(['category_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_categories')->restrictOnDelete();
            $table->unique(['policy_id', 'category_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_policies
                ADD CONSTRAINT expense_policies_name_not_blank CHECK (length(btrim(name)) > 0),
                ADD CONSTRAINT expense_policies_no_invoice_cap_positive CHECK (no_invoice_cap_cents IS NULL OR no_invoice_cap_cents > 0),
                ADD CONSTRAINT expense_policies_no_invoice_request_cap_positive CHECK (no_invoice_request_cap_cents IS NULL OR no_invoice_request_cap_cents > 0),
                ADD CONSTRAINT expense_policies_scope_shape CHECK (
                    (scope = 'default' AND staff_group IS NULL AND job_grade_id IS NULL)
                    OR (scope = 'staff_group' AND staff_group IN ('unionized', 'trusted') AND job_grade_id IS NULL)
                    OR (scope = 'job_grade' AND job_grade_id IS NOT NULL AND staff_group IS NULL)
                );

            ALTER TABLE expense_policy_caps
                ADD CONSTRAINT expense_policy_caps_positive CHECK (max_cents > 0);

            CREATE UNIQUE INDEX expense_policies_one_default ON expense_policies (tenant_id) WHERE scope = 'default';
            CREATE UNIQUE INDEX expense_policies_one_per_staff_group ON expense_policies (tenant_id, staff_group) WHERE scope = 'staff_group';
            CREATE UNIQUE INDEX expense_policies_one_per_job_grade ON expense_policies (tenant_id, job_grade_id) WHERE scope = 'job_grade';
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_policy_caps');
        Schema::dropIfExists('expense_policies');
    }
};
