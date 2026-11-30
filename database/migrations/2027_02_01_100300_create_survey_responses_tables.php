<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\TenureBand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The answers of the custom surveys.
 *
 * Anonymous: insert-only and with no way back to the person: no employee, invitation, token or device, and no date or
 * time (the order or the moment would tell). A response carries only its application and the coarse group copied from
 * the invitation; the open texts live apart, with no group and no link to the response, so a recognizable text never
 * drags along the rest of its author's answers. Only the demo company's rows may be deleted, to reset it.
 *
 * Identified: the person of the roster, or the name the person wrote (open link or tablet), exactly one of them (a blank
 * name is no one); one answer per person and application. These are read by person on purpose, and never by an anonymous survey.
 */
return new class extends Migration
{
    private const array INSERT_ONLY = ['survey_responses', 'survey_comments'];

    public function up(): void
    {
        Schema::create('survey_responses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->uuid('work_center_id')->nullable();
            $table->uuid('area_id')->nullable();
            $table->string('tenure_band', 10)->nullable();
            $table->jsonb('answers');

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('survey_applications')->restrictOnDelete();
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->foreign(['area_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('areas')->restrictOnDelete();
            $table->index(['tenant_id', 'application_id']);
        });

        $bands = implode(', ', array_map(fn (TenureBand $band): string => "'{$band->value}'", TenureBand::cases()));
        DB::statement("ALTER TABLE survey_responses ADD CONSTRAINT survey_responses_tenure_known CHECK (tenure_band IS NULL OR tenure_band IN ({$bands}))");

        Schema::create('survey_comments', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->string('question_key', 60);
            $table->text('body');

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('survey_applications')->restrictOnDelete();
            $table->index(['tenant_id', 'application_id']);
        });

        foreach (self::INSERT_ONLY as $table) {
            DB::unprepared(<<<SQL
                CREATE OR REPLACE FUNCTION {$table}_insert_only() RETURNS trigger AS \$\$
                BEGIN
                    IF TG_OP = 'DELETE' THEN
                        IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                            RETURN OLD;
                        END IF;
                    END IF;

                    RAISE EXCEPTION '{$table} is insert-only';
                END;
                \$\$ LANGUAGE plpgsql;

                CREATE TRIGGER {$table}_no_update_delete
                    BEFORE UPDATE OR DELETE ON {$table}
                    FOR EACH ROW EXECUTE FUNCTION {$table}_insert_only();

                CREATE TRIGGER {$table}_no_truncate
                    BEFORE TRUNCATE ON {$table}
                    FOR EACH STATEMENT EXECUTE FUNCTION {$table}_insert_only();
            SQL);
        }

        Schema::create('survey_identified_responses', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->uuid('employee_id')->nullable();
            $table->string('respondent_name', 120)->nullable();
            $table->jsonb('answers');
            $table->timestampTz('submitted_at');

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('survey_applications')->restrictOnDelete();
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->index(['tenant_id', 'application_id']);
        });

        DB::statement("ALTER TABLE survey_identified_responses ADD CONSTRAINT survey_identified_responses_one_respondent CHECK ((employee_id IS NULL) <> (respondent_name IS NULL) AND (respondent_name IS NULL OR btrim(respondent_name) <> ''))");
        DB::statement('CREATE UNIQUE INDEX survey_identified_responses_one_per_person ON survey_identified_responses (application_id, employee_id) WHERE employee_id IS NOT NULL');
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_identified_responses');

        foreach (self::INSERT_ONLY as $table) {
            Schema::dropIfExists($table);
            DB::unprepared("DROP FUNCTION IF EXISTS {$table}_insert_only()");
        }
    }
};
