<?php

declare(strict_types=1);

use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The links a work center shares so its people ask to be registered themselves, and the requests they send. One link at a
 * time is live per center (open or paused, `closed_at` empty); a closed one stays for its history. The link is found by the
 * hash of its token; the token and the keyword are kept encrypted. A request keeps what the person wrote, what it may
 * repeat (found when it arrived) and who decided it; areas and employees are never deleted, so their keys restrict.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('signup_links', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('work_center_id');
            $table->uuid('area_id')->nullable();
            $table->string('status', 10)->default(SignupLinkStatus::Open->value);
            $table->timestampTz('expires_at');
            $table->text('keyword')->nullable();
            $table->char('token_hash', 64)->unique();
            $table->text('token_encrypted');
            $table->foreignId('created_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('closed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->foreign(['area_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('areas')->restrictOnDelete();
            $table->unique(['id', 'tenant_id'], 'signup_links_id_tenant_unique');
        });

        $linkStatuses = $this->values(SignupLinkStatus::cases());

        DB::statement(<<<SQL
            ALTER TABLE signup_links
                ADD CONSTRAINT signup_links_status_known CHECK (status IN ({$linkStatuses})),
                ADD CONSTRAINT signup_links_closed_at CHECK ((status = 'closed') = (closed_at IS NOT NULL))
        SQL);
        DB::statement('CREATE UNIQUE INDEX signup_links_one_live_per_center ON signup_links (tenant_id, work_center_id) WHERE closed_at IS NULL');

        Schema::create('signup_requests', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('signup_link_id');
            $table->uuid('work_center_id');
            $table->string('name', 150);
            $table->string('gender', 10);
            $table->string('email', 254)->nullable();
            $table->string('mobile', 16)->nullable();
            $table->string('job_title', 120)->nullable();
            $table->string('area_name', 120)->nullable();
            $table->string('status', 10)->default(SignupRequestStatus::Pending->value);
            $table->string('duplicate_match', 10)->nullable();
            $table->uuid('matched_employee_id')->nullable();
            $table->unsignedSmallInteger('notice_version');
            $table->foreignId('decided_by_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('decided_at')->nullable();
            $table->uuid('employee_id')->nullable();
            $table->timestampsTz();

            $table->foreign(['signup_link_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('signup_links')->cascadeOnDelete();
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->foreign(['matched_employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->index(['tenant_id', 'status', 'created_at']);
            $table->index(['tenant_id', 'email']);
            $table->index(['tenant_id', 'mobile']);
            $table->index(['status', 'decided_at']);
        });

        $statuses = $this->values(SignupRequestStatus::cases());
        $genders = $this->values(Gender::cases());
        $matches = $this->values(SignupMatch::cases());

        DB::statement(<<<SQL
            ALTER TABLE signup_requests
                ADD CONSTRAINT signup_requests_status_known CHECK (status IN ({$statuses})),
                ADD CONSTRAINT signup_requests_gender_known CHECK (gender IN ({$genders})),
                ADD CONSTRAINT signup_requests_match_known CHECK (duplicate_match IS NULL OR duplicate_match IN ({$matches})),
                ADD CONSTRAINT signup_requests_contact CHECK (email IS NOT NULL OR mobile IS NOT NULL),
                ADD CONSTRAINT signup_requests_email_lower CHECK (email IS NULL OR email = lower(email)),
                ADD CONSTRAINT signup_requests_mobile_e164 CHECK (mobile IS NULL OR mobile ~ '^\+[1-9][0-9]{6,14}$'),
                ADD CONSTRAINT signup_requests_name_present CHECK (btrim(name) <> ''),
                ADD CONSTRAINT signup_requests_notice_version CHECK (notice_version >= 1),
                ADD CONSTRAINT signup_requests_decided_at CHECK ((status = 'pending') = (decided_at IS NULL))
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('signup_requests');
        Schema::dropIfExists('signup_links');
    }

    /**
     * @param  list<BackedEnum>  $cases
     */
    private function values(array $cases): string
    {
        return implode(', ', array_map(fn (BackedEnum $case): string => "'{$case->value}'", $cases));
    }
};
