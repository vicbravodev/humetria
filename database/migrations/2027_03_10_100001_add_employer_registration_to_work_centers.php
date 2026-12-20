<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The employer registration with the IMSS of a work center (Disposiciones de la STPS, Cuarta II): the IMSS gives one per
 * establishment, so it is the center's, not the company's. Optional, since the Cuarta asks for the RFC or this; a letter and
 * ten digits. Nullable, so the code of the previous release keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('work_centers', function (Blueprint $table) {
            $table->string('employer_registration')->nullable();
        });

        DB::statement("ALTER TABLE work_centers ADD CONSTRAINT work_centers_employer_registration_format CHECK (employer_registration ~ '^[A-Z][0-9]{10}$')");
    }

    public function down(): void
    {
        Schema::table('work_centers', function (Blueprint $table) {
            $table->dropColumn('employer_registration');
        });
    }
};
