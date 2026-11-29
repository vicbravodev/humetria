<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Closing a vacancy ends the applications still in its process (`closed`), each with its own step in the history (event
 * `closed`, in the same stage): the retention of those candidates starts then.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE applications DROP CONSTRAINT applications_disposition_known');
        DB::statement("ALTER TABLE applications ADD CONSTRAINT applications_disposition_known CHECK (disposition IN ('active', 'rejected', 'withdrawn', 'hired', 'closed'))");
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer', 'accepted', 'declined', 'hired', 'closed'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer', 'accepted', 'declined', 'hired'))");
        DB::statement('ALTER TABLE applications DROP CONSTRAINT applications_disposition_known');
        DB::statement("ALTER TABLE applications ADD CONSTRAINT applications_disposition_known CHECK (disposition IN ('active', 'rejected', 'withdrawn', 'hired'))");
    }
};
