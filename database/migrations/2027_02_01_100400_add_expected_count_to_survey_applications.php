<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How many people an application expects («Personas esperadas»), when whoever makes it says: it only draws the bar of
 * answers against them. It never touches the minimum per group nor anything of privacy.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_applications', function (Blueprint $table) {
            $table->integer('expected_count')->nullable();
        });

        DB::statement('ALTER TABLE survey_applications ADD CONSTRAINT survey_applications_expected_count_positive CHECK (expected_count IS NULL OR expected_count >= 1)');
    }

    public function down(): void
    {
        Schema::table('survey_applications', function (Blueprint $table) {
            $table->dropColumn('expected_count');
        });
    }
};
