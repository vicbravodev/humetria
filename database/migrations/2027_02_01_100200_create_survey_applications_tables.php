<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\TenureBand;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each time a survey is applied (a version, its dates in Mexico's time, how people enter, the values of its fields and
 * its audience, and the minimum per group frozen at launch), and the people of the roster invited to it. An open link is
 * found by the hash of its token; the token itself is kept encrypted only to draw the QR again.
 *
 * The invitation keeps the hash of a one-time link and the coarse group the person was invited in, fixed at launch. Only
 * `answered` says that someone answered: no hour of it (no `created_at`, `updated_at` or `answered_at`), and no key from
 * here to the answers. `invited_at` is when the link went out, never when it was used.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('survey_applications', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('survey_id');
            $table->uuid('version_id');
            $table->string('name', 120);
            $table->string('entry', 10);
            $table->string('status', 10)->default(ApplicationStatus::Draft->value);
            $table->date('opens_on');
            $table->date('closes_on');
            $table->jsonb('field_values');
            $table->jsonb('audience');
            $table->unsignedSmallInteger('min_group')->nullable();
            $table->char('public_token_hash', 64)->nullable()->unique();
            $table->text('public_token_encrypted')->nullable();
            $table->timestampsTz();

            $table->foreign(['survey_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('surveys')->restrictOnDelete();
            $table->foreign(['version_id', 'survey_id', 'tenant_id'])->references(['id', 'survey_id', 'tenant_id'])->on('survey_versions')->restrictOnDelete();
            $table->unique(['id', 'tenant_id'], 'survey_applications_id_tenant_unique');
            $table->index(['status', 'opens_on']);
            $table->index(['status', 'closes_on']);
        });

        $entries = $this->values(EntryChannel::cases());
        $statuses = $this->values(ApplicationStatus::cases());

        DB::statement(<<<SQL
            ALTER TABLE survey_applications
                ADD CONSTRAINT survey_applications_entry_known CHECK (entry IN ({$entries})),
                ADD CONSTRAINT survey_applications_status_known CHECK (status IN ({$statuses})),
                ADD CONSTRAINT survey_applications_closes_after_opens CHECK (closes_on >= opens_on),
                ADD CONSTRAINT survey_applications_min_group_range CHECK (min_group IS NULL OR min_group BETWEEN 1 AND 50)
        SQL);

        Schema::create('survey_invitations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('application_id');
            $table->uuid('employee_id');
            $table->char('token_hash', 64)->nullable()->unique();
            $table->smallInteger('token_version')->default(0);
            $table->string('invitation_status', 20)->nullable();
            $table->uuid('invitation_batch')->nullable();
            $table->string('invited_via', 10)->nullable();
            $table->timestampTz('invited_at')->nullable();
            $table->boolean('answered')->default(false);
            $table->boolean('cancelled')->default(false);
            $table->uuid('work_center_id')->nullable();
            $table->uuid('area_id')->nullable();
            $table->string('tenure_band', 10)->nullable();

            $table->foreign(['application_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('survey_applications')->cascadeOnDelete();
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->foreign(['area_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('areas')->restrictOnDelete();
            $table->unique(['application_id', 'employee_id']);
        });

        $invitationStatuses = $this->values(InvitationStatus::cases());
        $bands = $this->values(TenureBand::cases());

        DB::statement(<<<SQL
            ALTER TABLE survey_invitations
                ADD CONSTRAINT survey_invitations_status_known CHECK (invitation_status IS NULL OR invitation_status IN ({$invitationStatuses})),
                ADD CONSTRAINT survey_invitations_invited_via_known CHECK (invited_via IS NULL OR invited_via IN ('mail', 'whatsapp')),
                ADD CONSTRAINT survey_invitations_tenure_known CHECK (tenure_band IS NULL OR tenure_band IN ({$bands}))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_invitations');
        Schema::dropIfExists('survey_applications');
    }

    /**
     * @param  list<BackedEnum>  $cases
     */
    private function values(array $cases): string
    {
        return implode(', ', array_map(fn (BackedEnum $case): string => "'{$case->value}'", $cases));
    }
};
