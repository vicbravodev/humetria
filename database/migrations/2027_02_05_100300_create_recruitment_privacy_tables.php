<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento, privacy and access (design 2026-11-26-recruitment §6.4 and §6.9): what each candidate consented to and under
 * which version of the notice, the ARCO requests with their due date, the people a manager may act as hiring manager from the
 * portal, and the single-use links of a candidate (only the hash of the token is kept).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidate_consents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->string('purpose', 20);
            $table->integer('notice_version');
            $table->timestampTz('given_at');
            $table->timestampTz('revoked_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
            $table->index(['tenant_id', 'candidate_id', 'purpose']);
        });

        Schema::create('data_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->string('type', 13);
            $table->timestampTz('received_at');
            $table->date('due_on');
            $table->string('status', 8)->default('open');
            $table->timestampTz('answered_at')->nullable();
            $table->foreignId('answered_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampsTz();

            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
            $table->index(['tenant_id', 'status', 'due_on']);
        });

        Schema::create('hiring_managers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->foreignId('enabled_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('enabled_at');
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->cascadeOnDelete();
            $table->unique(['tenant_id', 'employee_id']);
        });

        Schema::create('candidate_access_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->char('token_hash', 64)->unique();
            $table->timestampTz('expires_at');
            $table->timestampTz('used_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE candidate_consents
                ADD CONSTRAINT candidate_consents_purpose_known CHECK (purpose IN ('process', 'talent_pool', 'ai_assessment_notice')),
                ADD CONSTRAINT candidate_consents_notice_version_positive CHECK (notice_version >= 1);

            ALTER TABLE data_requests
                ADD CONSTRAINT data_requests_type_known CHECK (type IN ('access', 'rectification', 'cancellation', 'opposition')),
                ADD CONSTRAINT data_requests_status_known CHECK (status IN ('open', 'answered')),
                ADD CONSTRAINT data_requests_answered_with_date CHECK ((status = 'answered') = (answered_at IS NOT NULL));
        SQL);
    }

    public function down(): void
    {
        foreach (['candidate_access_tokens', 'hiring_managers', 'data_requests', 'candidate_consents'] as $table) {
            Schema::dropIfExists($table);
        }
    }
};
