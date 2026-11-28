<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** Hiring brings an application to the hired stage of its vacancy, and the history says so with its own event (`hired`). */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer', 'hired'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer'))");
    }
};
