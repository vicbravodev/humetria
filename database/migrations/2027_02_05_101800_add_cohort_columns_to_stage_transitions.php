<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each step of the history keeps, beside its application, what the metrics need once the retention empties application_id:
 * a copy of the application's id (`application_ref`, a random id with no foreign key and nothing personal), the day it
 * applied (`applied_at`, its cohort) and whether it came from inside the company (`internal`), as they were when written.
 * The trigger already freezes every column but application_id. No company has rows yet: nothing to fill.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stage_transitions ADD COLUMN application_ref uuid NOT NULL, ADD COLUMN applied_at timestamptz NOT NULL, ADD COLUMN internal boolean NOT NULL');
        DB::statement('CREATE INDEX stage_transitions_cohort ON stage_transitions (tenant_id, applied_at)');
    }

    public function down(): void
    {
        Schema::table('stage_transitions', function (Blueprint $table): void {
            $table->dropIndex('stage_transitions_cohort');
            $table->dropColumn(['application_ref', 'applied_at', 'internal']);
        });
    }
};
