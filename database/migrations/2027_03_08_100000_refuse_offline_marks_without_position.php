<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A mark made without a connection and delivered with no position, where one is asked, is kept as rejected with its reason
 * (`no_position`): no mark is taken without its location (Victor, 2026-12-10). Only widens the reasons, so an older release
 * still runs on it.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->reasons("'ticket_expired', 'person_inactive', 'agreement_not_accepted', 'sequence_conflict', 'wrong_center', 'pass_expired', 'no_position'");
    }

    public function down(): void
    {
        // Fails while a delivery rejected for its position exists: the deliveries are the record, so they are not deleted here.
        $this->reasons("'ticket_expired', 'person_inactive', 'agreement_not_accepted', 'sequence_conflict', 'wrong_center', 'pass_expired'");
    }

    private function reasons(string $reasons): void
    {
        DB::statement('ALTER TABLE attendance_offline_marks DROP CONSTRAINT attendance_offline_marks_reason_known');
        DB::statement("ALTER TABLE attendance_offline_marks ADD CONSTRAINT attendance_offline_marks_reason_known CHECK (reason IN ({$reasons}))");
    }
};
