<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento, the side of the company (design 2026-11-26-recruitment §6.1): its settings and catalogs, the pipeline
 * templates, the requisitions a manager asks for and the vacancies with what hangs from them. Every child points at its
 * parent with the tenant too, so a row can never cross companies. Each enum column has its check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_settings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->smallInteger('retention_months');
            $table->smallInteger('talent_pool_months');
            $table->smallInteger('block_days');
            $table->smallInteger('rejection_delay_hours');
            $table->boolean('offers_always_need_approval');
            $table->boolean('ai_enabled');
            $table->text('privacy_notice')->nullable();
            $table->integer('privacy_notice_version');
            $table->text('non_discrimination_statement')->nullable();
            $table->jsonb('email_templates')->default('{}');
            $table->timestampsTz();
        });

        foreach (['rejection_reasons', 'sources'] as $catalog) {
            Schema::create($catalog, function (Blueprint $table) {
                $table->uuid('id')->primary();
                $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
                $table->string('name', 120);
                $table->smallInteger('position')->default(0);
                $table->timestampTz('archived_at')->nullable();
                $table->timestampsTz();

                $table->unique(['id', 'tenant_id']);
            });
            DB::statement("CREATE UNIQUE INDEX {$catalog}_tenant_name_unique ON {$catalog} (tenant_id, lower(name))");
        }

        Schema::create('pipeline_templates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('is_default')->default(false);
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id']);
        });
        DB::statement('CREATE UNIQUE INDEX pipeline_templates_one_default ON pipeline_templates (tenant_id) WHERE is_default');

        Schema::create('requisitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('requested_by_employee_id');
            $table->string('job_title', 160);
            $table->string('job_category', 120)->nullable();
            $table->string('job_level', 120)->nullable();
            $table->uuid('work_center_id');
            $table->string('area', 160)->nullable();
            $table->smallInteger('openings_count');
            $table->string('reason', 11);
            $table->uuid('replaces_employee_id')->nullable();
            $table->bigInteger('salary_min_cents')->nullable();
            $table->bigInteger('salary_max_cents')->nullable();
            $table->string('salary_unit', 5)->nullable();
            $table->text('justification');
            $table->string('status', 9)->default('pending');
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['requested_by_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['replaces_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('requisition_approvals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('requisition_id');
            $table->foreignId('approver_user_id')->constrained('users')->restrictOnDelete();
            $table->smallInteger('step');
            $table->string('decision', 8)->nullable();
            $table->text('note')->nullable();
            $table->timestampTz('decided_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['requisition_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('requisitions')->cascadeOnDelete();
            $table->unique(['requisition_id', 'step']);
        });

        Schema::create('vacancies', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('title', 160);
            $table->string('slug', 180);
            $table->string('job_category', 120)->nullable();
            $table->string('job_level', 120)->nullable();
            $table->uuid('work_center_id')->nullable();
            $table->string('area', 160)->nullable();
            $table->string('work_mode', 6)->nullable();
            $table->string('employment_type', 10)->nullable();
            $table->bigInteger('salary_min_cents')->nullable();
            $table->bigInteger('salary_max_cents')->nullable();
            $table->string('salary_unit', 5)->nullable();
            $table->text('description')->nullable();
            $table->string('audience', 8)->default('external');
            $table->string('status', 6)->default('draft');
            $table->string('origin', 11)->default('hr');
            $table->uuid('requisition_id')->nullable()->unique();
            $table->uuid('hiring_manager_employee_id')->nullable();
            $table->boolean('ai_enabled')->default(false);
            $table->timestampTz('published_at')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->string('close_reason', 160)->nullable();
            $table->timestampsTz();

            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->foreign(['requisition_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('requisitions')->restrictOnDelete();
            $table->foreign(['hiring_manager_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['tenant_id', 'slug']);
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('vacancy_interviewers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('vacancy_id');
            $table->string('interviewer_key', 60);
            $table->timestampsTz();

            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->cascadeOnDelete();
            $table->unique(['vacancy_id', 'interviewer_key']);
        });

        Schema::create('vacancy_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('vacancy_id');
            $table->text('text');
            $table->string('type', 6);
            $table->jsonb('options')->nullable();
            $table->boolean('knockout')->default(false);
            $table->jsonb('knockout_answer')->nullable();
            $table->smallInteger('position')->default(0);
            $table->timestampsTz();

            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->cascadeOnDelete();
        });

        // filled_by_application_id gets its foreign key with the applications table.
        Schema::create('vacancy_openings', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('vacancy_id');
            $table->string('status', 9)->default('open');
            $table->uuid('filled_by_application_id')->nullable();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->cascadeOnDelete();
        });

        Schema::create('job_criteria', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('vacancy_id');
            $table->text('text');
            $table->string('kind', 9);
            $table->smallInteger('position')->default(0);
            $table->timestampsTz();

            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->cascadeOnDelete();
            $table->unique(['id', 'tenant_id']);
        });

        // A stage belongs to a template or, copied from it, to a vacancy; never to both.
        Schema::create('pipeline_stages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('pipeline_template_id')->nullable();
            $table->uuid('vacancy_id')->nullable();
            $table->string('name', 120);
            $table->string('type', 10);
            $table->smallInteger('position')->default(0);
            $table->boolean('notify_candidate')->default(false);
            $table->timestampsTz();

            $table->foreign(['pipeline_template_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('pipeline_templates')->cascadeOnDelete();
            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->cascadeOnDelete();
            $table->unique(['id', 'tenant_id']);
            // An application points at a stage of its own vacancy.
            $table->unique(['id', 'tenant_id', 'vacancy_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE recruitment_settings
                ADD CONSTRAINT recruitment_settings_periods_positive CHECK (retention_months > 0 AND talent_pool_months > 0 AND block_days > 0 AND rejection_delay_hours >= 0),
                ADD CONSTRAINT recruitment_settings_notice_version_positive CHECK (privacy_notice_version >= 1);

            ALTER TABLE requisitions
                ADD CONSTRAINT requisitions_openings_positive CHECK (openings_count > 0),
                ADD CONSTRAINT requisitions_reason_known CHECK (reason IN ('new', 'replacement')),
                ADD CONSTRAINT requisitions_salary_unit_known CHECK (salary_unit IN ('MONTH', 'DAY', 'HOUR')),
                ADD CONSTRAINT requisitions_salary_range CHECK (salary_min_cents IS NULL OR salary_max_cents IS NULL OR salary_min_cents <= salary_max_cents),
                ADD CONSTRAINT requisitions_status_known CHECK (status IN ('pending', 'approved', 'rejected', 'withdrawn'));

            ALTER TABLE requisition_approvals
                ADD CONSTRAINT requisition_approvals_step_positive CHECK (step >= 1),
                ADD CONSTRAINT requisition_approvals_decision_known CHECK (decision IN ('approved', 'rejected')),
                ADD CONSTRAINT requisition_approvals_decided_with_date CHECK ((decision IS NULL) = (decided_at IS NULL));

            ALTER TABLE vacancies
                ADD CONSTRAINT vacancies_work_mode_known CHECK (work_mode IN ('onsite', 'hybrid', 'remote')),
                ADD CONSTRAINT vacancies_employment_type_known CHECK (employment_type IN ('FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'PER_DIEM', 'OTHER')),
                ADD CONSTRAINT vacancies_salary_unit_known CHECK (salary_unit IN ('MONTH', 'DAY', 'HOUR')),
                ADD CONSTRAINT vacancies_salary_range CHECK (salary_min_cents IS NULL OR salary_max_cents IS NULL OR salary_min_cents <= salary_max_cents),
                ADD CONSTRAINT vacancies_audience_known CHECK (audience IN ('external', 'internal', 'both')),
                ADD CONSTRAINT vacancies_status_known CHECK (status IN ('draft', 'open', 'paused', 'closed')),
                ADD CONSTRAINT vacancies_origin_known CHECK (origin IN ('hr', 'requisition')),
                ADD CONSTRAINT vacancies_origin_with_requisition CHECK ((origin = 'requisition') = (requisition_id IS NOT NULL));

            ALTER TABLE vacancy_interviewers
                ADD CONSTRAINT vacancy_interviewers_key_shape CHECK (interviewer_key ~ '^(user:[0-9]+|employee:[0-9a-f-]{36})$');

            ALTER TABLE vacancy_questions
                ADD CONSTRAINT vacancy_questions_type_known CHECK (type IN ('text', 'yes_no', 'choice', 'file'));

            ALTER TABLE vacancy_openings
                ADD CONSTRAINT vacancy_openings_status_known CHECK (status IN ('open', 'filled', 'cancelled'));

            ALTER TABLE job_criteria
                ADD CONSTRAINT job_criteria_kind_known CHECK (kind IN ('required', 'preferred'));

            ALTER TABLE pipeline_stages
                ADD CONSTRAINT pipeline_stages_type_known CHECK (type IN ('applied', 'screening', 'interview', 'assessment', 'offer', 'hired')),
                ADD CONSTRAINT pipeline_stages_one_owner CHECK (num_nonnulls(pipeline_template_id, vacancy_id) = 1);

            CREATE UNIQUE INDEX pipeline_stages_one_applied_per_template ON pipeline_stages (pipeline_template_id) WHERE type = 'applied';
            CREATE UNIQUE INDEX pipeline_stages_one_hired_per_template ON pipeline_stages (pipeline_template_id) WHERE type = 'hired';
            CREATE UNIQUE INDEX pipeline_stages_one_applied_per_vacancy ON pipeline_stages (vacancy_id) WHERE type = 'applied';
            CREATE UNIQUE INDEX pipeline_stages_one_hired_per_vacancy ON pipeline_stages (vacancy_id) WHERE type = 'hired';
        SQL);
    }

    public function down(): void
    {
        foreach (['pipeline_stages', 'job_criteria', 'vacancy_openings', 'vacancy_questions', 'vacancy_interviewers', 'vacancies', 'requisition_approvals', 'requisitions', 'pipeline_templates', 'sources', 'rejection_reasons', 'recruitment_settings'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
