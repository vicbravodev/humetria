<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento, the candidates (design 2026-11-26-recruitment §6.1 and §6.9): one person per email in a company, never
 * their age, sex, marital status, photo or health; their files, never overwritten (the current CV is the latest); one
 * application per vacancy; and the history of the stages, which only takes inserts and outlives the application it tells
 * of, so the metrics never depend on an application that the retention already deleted.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('candidates', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 160);
            $table->string('email', 254);
            $table->string('mobile', 20)->nullable();
            $table->string('linkedin_url', 300)->nullable();
            $table->uuid('employee_id')->nullable();
            $table->timestampTz('blocked_at')->nullable();
            $table->timestampTz('retention_starts_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['id', 'tenant_id']);
        });
        DB::statement('CREATE UNIQUE INDEX candidates_tenant_email_unique ON candidates (tenant_id, lower(email))');

        Schema::create('applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->uuid('vacancy_id');
            $table->uuid('pipeline_stage_id');
            $table->uuid('source_id');
            $table->uuid('employee_id')->nullable();
            // Encrypted: a ciphertext is no JSON, so it is text.
            $table->text('answers')->nullable();
            $table->string('disposition', 9)->default('active');
            $table->uuid('rejection_reason_id')->nullable();
            $table->timestampTz('disposed_at')->nullable();
            $table->foreignId('disposed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('knockout_failed_at')->nullable();
            $table->timestampTz('applied_at');
            $table->timestampsTz();

            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->restrictOnDelete();
            $table->foreign(['pipeline_stage_id', 'tenant_id', 'vacancy_id'], 'applications_stage_of_the_vacancy')->references(['id', 'tenant_id', 'vacancy_id'])->on('pipeline_stages')->restrictOnDelete();
            $table->foreign(['source_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('sources')->restrictOnDelete();
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['rejection_reason_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('rejection_reasons')->restrictOnDelete();
            $table->unique(['candidate_id', 'vacancy_id'], 'applications_candidate_vacancy_unique');
            $table->unique(['id', 'tenant_id']);
            $table->unique(['id', 'tenant_id', 'vacancy_id']);
            $table->index(['tenant_id', 'vacancy_id', 'disposition']);
        });

        Schema::create('candidate_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->uuid('application_id')->nullable();
            $table->string('kind', 12);
            $table->string('path', 500);
            $table->string('mime', 120);
            $table->bigInteger('bytes');
            $table->string('original_name', 255);
            $table->text('extracted_text')->nullable();
            $table->string('text_status', 10)->default('pending');
            $table->timestampsTz();

            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
            $table->index(['tenant_id', 'candidate_id', 'kind', 'created_at']);
        });

        Schema::create('stage_transitions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('vacancy_id');
            $table->uuid('application_id')->nullable();
            $table->string('from_type', 10)->nullable();
            $table->string('to_type', 10);
            $table->uuid('source_id');
            $table->string('actor_key', 60)->nullable();
            $table->timestampTz('occurred_at');
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['vacancy_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('vacancies')->restrictOnDelete();
            $table->foreign(['source_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('sources')->restrictOnDelete();
            $table->index(['tenant_id', 'vacancy_id', 'occurred_at']);
            $table->index('application_id');
        });

        // Deleting an application empties only its own column: SET NULL (column) keeps the tenant and the vacancy of the row.
        DB::unprepared(<<<'SQL'
            ALTER TABLE candidate_files
                ADD CONSTRAINT candidate_files_application_of_the_company FOREIGN KEY (application_id, tenant_id)
                    REFERENCES applications (id, tenant_id) ON DELETE SET NULL (application_id),
                ADD CONSTRAINT candidate_files_kind_known CHECK (kind IN ('cv', 'attachment', 'offer_letter')),
                ADD CONSTRAINT candidate_files_text_status_known CHECK (text_status IN ('pending', 'ok', 'unreadable')),
                ADD CONSTRAINT candidate_files_bytes_positive CHECK (bytes > 0);

            ALTER TABLE vacancy_openings
                ADD CONSTRAINT vacancy_openings_filled_by_application FOREIGN KEY (filled_by_application_id, tenant_id, vacancy_id)
                    REFERENCES applications (id, tenant_id, vacancy_id) ON DELETE SET NULL (filled_by_application_id);

            ALTER TABLE applications
                ADD CONSTRAINT applications_disposition_known CHECK (disposition IN ('active', 'rejected', 'withdrawn', 'hired')),
                ADD CONSTRAINT applications_disposed_with_date CHECK ((disposition = 'active') = (disposed_at IS NULL));

            ALTER TABLE stage_transitions
                ADD CONSTRAINT stage_transitions_application_of_the_vacancy FOREIGN KEY (application_id, tenant_id, vacancy_id)
                    REFERENCES applications (id, tenant_id, vacancy_id) ON DELETE SET NULL (application_id),
                ADD CONSTRAINT stage_transitions_from_type_known CHECK (from_type IN ('applied', 'screening', 'interview', 'assessment', 'offer', 'hired')),
                ADD CONSTRAINT stage_transitions_to_type_known CHECK (to_type IN ('applied', 'screening', 'interview', 'assessment', 'offer', 'hired')),
                ADD CONSTRAINT stage_transitions_actor_key_shape CHECK (actor_key ~ '^(user:[0-9]+|employee:[0-9a-f-]{36}|candidate)$');

            -- Only inserts, with two exceptions: the foreign key emptying application_id when its application is deleted, and
            -- deleting a row of the demo company, so its reset can wipe it (2027_01_19_100000_let_the_demo_company_be_wiped).
            CREATE OR REPLACE FUNCTION stage_transitions_append_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                        RETURN OLD;
                    END IF;
                END IF;

                IF TG_OP = 'UPDATE' THEN
                    IF OLD.application_id IS NOT NULL AND NEW.application_id IS NULL
                        AND (to_jsonb(NEW) - 'application_id') = (to_jsonb(OLD) - 'application_id') THEN
                        RETURN NEW;
                    END IF;
                END IF;

                RAISE EXCEPTION 'stage_transitions is append-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER stage_transitions_no_update_delete
                BEFORE UPDATE OR DELETE ON stage_transitions
                FOR EACH ROW EXECUTE FUNCTION stage_transitions_append_only();

            CREATE TRIGGER stage_transitions_no_truncate
                BEFORE TRUNCATE ON stage_transitions
                FOR EACH STATEMENT EXECUTE FUNCTION stage_transitions_append_only();
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE vacancy_openings DROP CONSTRAINT IF EXISTS vacancy_openings_filled_by_application');

        foreach (['stage_transitions', 'candidate_files', 'applications', 'candidates'] as $table) {
            Schema::dropIfExists($table);
        }

        DB::unprepared('DROP FUNCTION IF EXISTS stage_transitions_append_only()');
    }
};
