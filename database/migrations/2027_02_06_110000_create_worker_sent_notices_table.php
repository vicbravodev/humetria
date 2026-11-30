<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WorkerAccess: a notice of the portal that goes by WhatsApp (an answer, a reminder), what its message needs when it runs: who,
 * the template, its words and the page. Kept a month (model:prune); followed in Messaging like an invitation.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_sent_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('template');
            $table->jsonb('parameters');
            $table->string('route_name');
            $table->string('subject_id');
            $table->timestampsTz();

            $table->index('created_at');
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
        });

        $this->checks("'campaign_participant', 'engagement_invitation', 'worker_access_link', 'worker_portal_notice'", "'campaign', 'engagement_survey', 'worker_access', 'worker_portal_notice'");
    }

    public function down(): void
    {
        // Fails while a row of a notice exists: its history is insert-only, so it is not deleted here.
        $this->checks("'campaign_participant', 'engagement_invitation', 'worker_access_link'", "'campaign', 'engagement_survey', 'worker_access'");
        Schema::dropIfExists('worker_sent_notices');
    }

    private function checks(string $invitationTypes, string $sourceTypes): void
    {
        DB::statement('ALTER TABLE messaging_deliveries DROP CONSTRAINT messaging_deliveries_invitation_type_check');
        DB::statement('ALTER TABLE messaging_deliveries DROP CONSTRAINT messaging_deliveries_source_type_check');
        DB::statement("ALTER TABLE messaging_deliveries ADD CONSTRAINT messaging_deliveries_invitation_type_check CHECK (invitation_type IN ({$invitationTypes}))");
        DB::statement("ALTER TABLE messaging_deliveries ADD CONSTRAINT messaging_deliveries_source_type_check CHECK (source_type IN ({$sourceTypes}))");
    }
};
