<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The WhatsApp notices of Recruitment to a candidate are followed like the notices of the portal: the notice is both the
 * invitation and the source.
 */
return new class extends Migration
{
    private const string INVITATION_TYPES = "'campaign_participant', 'engagement_invitation', 'worker_access_link', 'worker_portal_notice', 'survey_invitation_anonymous', 'survey_invitation_identified'";

    private const string SOURCE_TYPES = "'campaign', 'engagement_survey', 'worker_access', 'worker_portal_notice', 'survey_application'";

    public function up(): void
    {
        $this->checks(self::INVITATION_TYPES.", 'candidate_notice'", self::SOURCE_TYPES.", 'candidate_notice'");
    }

    public function down(): void
    {
        // Fails while a row of a candidate notice exists: its history is insert-only, so it is not deleted here.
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
