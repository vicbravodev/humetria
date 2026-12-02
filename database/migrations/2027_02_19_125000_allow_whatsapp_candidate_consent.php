<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** A candidate may consent to the notices of their application by WhatsApp (C-06): its own purpose. */
return new class extends Migration
{
    private const string PURPOSES = "'process', 'talent_pool', 'ai_assessment_notice'";

    public function up(): void
    {
        $this->check(self::PURPOSES.", 'whatsapp'");
    }

    public function down(): void
    {
        DB::table('candidate_consents')->where('purpose', 'whatsapp')->delete();
        $this->check(self::PURPOSES);
    }

    private function check(string $purposes): void
    {
        DB::statement("ALTER TABLE candidate_consents DROP CONSTRAINT candidate_consents_purpose_known, ADD CONSTRAINT candidate_consents_purpose_known CHECK (purpose IN ({$purposes}))");
    }
};
