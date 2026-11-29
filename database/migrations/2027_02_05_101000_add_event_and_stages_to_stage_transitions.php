<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each row of the history says what happened (`event`) and between which stages (`from_stage_id`, `to_stage_id`): two
 * stages may share a type, and a rejection keeps the stage, so the types alone cannot tell. The types stay, for the metrics.
 * No backfill: nothing is in production. The append-only trigger compares whole rows, so the new columns are covered by it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('stage_transitions', function (Blueprint $table) {
            // A default only to add the column to rows already there (a local database); no writer relies on it.
            $table->string('event', 10)->default('moved');
            $table->uuid('from_stage_id')->nullable();
            $table->uuid('to_stage_id')->nullable();

            $table->foreign(['from_stage_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('pipeline_stages')->restrictOnDelete();
            $table->foreign(['to_stage_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('pipeline_stages')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE stage_transitions ALTER COLUMN event DROP DEFAULT');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn'))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');

        Schema::table('stage_transitions', function (Blueprint $table) {
            $table->dropForeign(['from_stage_id', 'tenant_id']);
            $table->dropForeign(['to_stage_id', 'tenant_id']);
            $table->dropColumn(['event', 'from_stage_id', 'to_stage_id']);
        });
    }
};
