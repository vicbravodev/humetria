<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Accepting an offer goes into the history with its own event (`accepted`): the metrics measure up to it (ISO/TS 30430),
 * and the offer itself goes with its candidate when the retention deletes them.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer', 'accepted', 'hired'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer', 'hired'))");
    }
};
