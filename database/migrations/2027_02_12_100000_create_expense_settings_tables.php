<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: what each company sets once (approval levels, threshold, days before the next manager steps in, days to prove an
 * advance, whether an open advance blocks another), the work centers where its people may ask, who approves for a person
 * when the org chart does not say it, and its catalogs of categories and projects. Categories and projects are archived,
 * never deleted: the lines that used them keep them.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->smallInteger('approval_levels')->default(1);
            $table->bigInteger('threshold_cents')->nullable();
            $table->smallInteger('escalation_business_days')->default(3);
            $table->smallInteger('proof_business_days')->default(10);
            $table->boolean('block_open_advances')->default(false);
            $table->timestampsTz();
        });

        Schema::create('expense_centers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('work_center_id');
            $table->timestampsTz();

            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->unique(['tenant_id', 'work_center_id']);
        });

        Schema::create('expense_approver_overrides', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id')->unique();
            $table->uuid('approver_employee_id');
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['approver_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->index(['tenant_id', 'approver_employee_id']);
        });

        Schema::create('expense_categories', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 80);
            $table->jsonb('sat_prefixes')->default('[]');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id']);
        });

        Schema::create('expense_projects', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_settings
                ADD CONSTRAINT expense_settings_approval_levels_range CHECK (approval_levels BETWEEN 1 AND 5),
                ADD CONSTRAINT expense_settings_threshold_positive CHECK (threshold_cents IS NULL OR threshold_cents > 0),
                ADD CONSTRAINT expense_settings_escalation_days_range CHECK (escalation_business_days BETWEEN 1 AND 30),
                ADD CONSTRAINT expense_settings_proof_days_range CHECK (proof_business_days BETWEEN 1 AND 60);

            ALTER TABLE expense_approver_overrides
                ADD CONSTRAINT expense_approver_overrides_not_self CHECK (employee_id <> approver_employee_id);

            ALTER TABLE expense_categories
                ADD CONSTRAINT expense_categories_name_not_blank CHECK (length(btrim(name)) > 0),
                ADD CONSTRAINT expense_categories_prefixes_list CHECK (jsonb_typeof(sat_prefixes) = 'array');

            ALTER TABLE expense_projects
                ADD CONSTRAINT expense_projects_name_not_blank CHECK (length(btrim(name)) > 0);

            CREATE UNIQUE INDEX expense_categories_name_in_use ON expense_categories (tenant_id, name) WHERE archived_at IS NULL;
            CREATE UNIQUE INDEX expense_projects_name_in_use ON expense_projects (tenant_id, name) WHERE archived_at IS NULL;
        SQL);
    }

    public function down(): void
    {
        foreach (['expense_projects', 'expense_categories', 'expense_approver_overrides', 'expense_centers', 'expense_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
