<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The invitations of Surveys are followed like the other survey invitations: one type per mode (each has its own template),
 * and the application as their source.
 */
return new class extends Migration
{
    private const string INVITATION_TYPES = "'campaign_participant', 'engagement_invitation', 'worker_access_link', 'worker_portal_notice'";

    private const string SOURCE_TYPES = "'campaign', 'engagement_survey', 'worker_access', 'worker_portal_notice'";

    public function up(): void
    {
        $this->checks(self::INVITATION_TYPES.", 'survey_invitation_anonymous', 'survey_invitation_identified'", self::SOURCE_TYPES.", 'survey_application'");
    }

    public function down(): void
    {
        // Fails while a row of a survey invitation exists: its history is insert-only, so it is not deleted here.
        $this->checks(self::INVITATION_TYPES, self::SOURCE_TYPES);
    }

    private function checks(string $invitationTypes, string $sourceTypes): void
    {
        DB::statement('ALTER TABLE messaging_deliveries DROP CONSTRAINT messaging_deliveries_invitation_type_check');
        DB::statement('ALTER TABLE messaging_deliveries DROP CONSTRAINT messaging_deliveries_source_type_check');
        DB::statement("ALTER TABLE messaging_deliveries ADD CONSTRAINT messaging_deliveries_invitation_type_check CHECK (invitation_type IN ({$invitationTypes}))");
        DB::statement("ALTER TABLE messaging_deliveries ADD CONSTRAINT messaging_deliveries_source_type_check CHECK (source_type IN ({$sourceTypes}))");
    }
};
