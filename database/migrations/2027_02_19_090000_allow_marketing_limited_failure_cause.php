<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Meta's 131049 (the per-person limit on MARKETING messages) gets its own cause, which falls back to mail. */
return new class extends Migration
{
    private const string CAUSES = "'invalid_token', 'template_not_approved', 'no_whatsapp_account', 'outside_window', 'rate_limited', 'server_error', 'timed_out', 'retries_exhausted', 'spam_limited', 'ecosystem_blocked', 'opted_out', 'invitation_closed', 'paused', 'disabled', 'unresolved', 'unknown_error'";

    public function up(): void
    {
        $this->check(self::CAUSES.", 'marketing_limited'");
    }

    public function down(): void
    {
        $this->check(self::CAUSES);
    }

    private function check(string $causes): void
    {
        DB::statement("ALTER TABLE messaging_delivery_events DROP CONSTRAINT messaging_delivery_events_failure_cause_check, ADD CONSTRAINT messaging_delivery_events_failure_cause_check CHECK (failure_cause IS NULL OR failure_cause IN ({$causes}))");
    }
};
