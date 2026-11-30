<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento, how a candidate is evaluated and offered the job (design 2026-11-26-recruitment §6.1): the interview kit of
 * each stage, with questions tied to a requirement of the profile and a 4-point scale; the interviews and each interviewer's
 * independent scorecard; the versioned offers; and the assessments of the AI, which never move a stage. They go with the
 * application when the retention deletes it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('interview_kits', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('pipeline_stage_id')->unique();
            $table->timestampsTz();

            $table->foreign(['pipeline_stage_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('pipeline_stages')->cascadeOnDelete();
            $table->unique(['id', 'tenant_id']);
        });

        Schema::create('kit_questions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('interview_kit_id');
            $table->uuid('job_criterion_id');
            $table->text('text');
            $table->jsonb('anchors');
            $table->smallInteger('position')->default(0);
            $table->timestampsTz();

            $table->foreign(['interview_kit_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('interview_kits')->cascadeOnDelete();
            $table->foreign(['job_criterion_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('job_criteria')->cascadeOnDelete();
        });

        Schema::create('interviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->uuid('pipeline_stage_id');
            $table->timestampTz('starts_at');
            $table->timestampTz('ends_at');
            $table->string('location', 255)->nullable();
            $table->string('meeting_url', 500)->nullable();
            $table->integer('sequence')->default(0);
            $table->timestampsTz();

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('applications')->cascadeOnDelete();
            $table->foreign(['pipeline_stage_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('pipeline_stages')->restrictOnDelete();
            $table->unique(['id', 'tenant_id']);
        });

        Schema::create('interview_interviewers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('interview_id');
            $table->string('interviewer_key', 60);
            $table->timestampsTz();

            $table->foreign(['interview_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('interviews')->cascadeOnDelete();
            $table->unique(['interview_id', 'interviewer_key']);
        });

        Schema::create('scorecards', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('interview_id');
            $table->string('interviewer_key', 60);
            $table->jsonb('scores')->default('{}');
            $table->string('recommendation', 10);
            $table->text('notes')->nullable();
            $table->timestampTz('submitted_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['interview_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('interviews')->cascadeOnDelete();
            $table->unique(['interview_id', 'interviewer_key']);
        });

        Schema::create('offers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->integer('version')->default(1);
            $table->string('status', 16)->default('draft');
            $table->bigInteger('salary_cents');
            $table->string('salary_unit', 5);
            $table->date('start_on');
            $table->string('contract_type', 16);
            $table->smallInteger('probation_days')->default(0);
            $table->boolean('management_or_specialist')->default(false);
            $table->text('conditions')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampTz('sent_at')->nullable();
            $table->timestampTz('answered_at')->nullable();
            $table->string('accepted_ip', 45)->nullable();
            $table->string('accepted_user_agent', 500)->nullable();
            $table->string('answered_by', 30)->nullable();
            $table->foreignId('approved_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('applications')->cascadeOnDelete();
            $table->unique(['application_id', 'version']);
            $table->index(['tenant_id', 'status']);
        });

        Schema::create('ai_assessments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->string('model', 120);
            $table->foreignId('requested_by_user_id')->constrained('users')->restrictOnDelete();
            $table->jsonb('verdicts');
            $table->smallInteger('met_count');
            $table->smallInteger('criteria_count');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('applications')->cascadeOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE kit_questions
                ADD CONSTRAINT kit_questions_four_anchors CHECK (jsonb_typeof(anchors) = 'array' AND jsonb_array_length(anchors) = 4);

            ALTER TABLE interviews
                ADD CONSTRAINT interviews_ends_after_start CHECK (ends_at > starts_at),
                ADD CONSTRAINT interviews_sequence_not_negative CHECK (sequence >= 0);

            ALTER TABLE interview_interviewers
                ADD CONSTRAINT interview_interviewers_key_shape CHECK (interviewer_key ~ '^(user:[0-9]+|employee:[0-9a-f-]{36})$');

            ALTER TABLE scorecards
                ADD CONSTRAINT scorecards_key_shape CHECK (interviewer_key ~ '^(user:[0-9]+|employee:[0-9a-f-]{36})$'),
                ADD CONSTRAINT scorecards_recommendation_known CHECK (recommendation IN ('strong_no', 'no', 'yes', 'strong_yes'));

            -- Probation: 30 days at most, 180 for management or a specialist (LFT, artículo 39-A).
            ALTER TABLE offers
                ADD CONSTRAINT offers_version_positive CHECK (version >= 1),
                ADD CONSTRAINT offers_status_known CHECK (status IN ('draft', 'pending_approval', 'approved', 'sent', 'accepted', 'declined', 'withdrawn', 'superseded')),
                ADD CONSTRAINT offers_salary_positive CHECK (salary_cents > 0),
                ADD CONSTRAINT offers_salary_unit_known CHECK (salary_unit IN ('MONTH', 'DAY', 'HOUR')),
                ADD CONSTRAINT offers_contract_type_known CHECK (contract_type IN ('indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training')),
                ADD CONSTRAINT offers_probation_days_range CHECK (probation_days BETWEEN 0 AND 180),
                ADD CONSTRAINT offers_probation_beyond_30_for_management CHECK (probation_days <= 30 OR management_or_specialist),
                ADD CONSTRAINT offers_answered_by_shape CHECK (answered_by ~ '^(candidate|user:[0-9]+)$');

            ALTER TABLE ai_assessments
                ADD CONSTRAINT ai_assessments_counts CHECK (met_count >= 0 AND met_count <= criteria_count);
        SQL);
    }

    public function down(): void
    {
        foreach (['ai_assessments', 'offers', 'scorecards', 'interview_interviewers', 'interviews', 'kit_questions', 'interview_kits'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
