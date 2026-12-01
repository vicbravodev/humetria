<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento: what RH did with a request when it answered it, so the answer says it and a cancelled person is not brought
 * back by hand: `rectified` (it corrected their data) or `cancelled` (it blocked them until the retention erases them).
 * Null for an answer alone.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->string('outcome', 10)->nullable();
        });
        DB::statement("ALTER TABLE data_requests ADD CONSTRAINT data_requests_outcome_known CHECK (outcome IS NULL OR outcome IN ('rectified', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->dropColumn('outcome');
        });
    }
};
