<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company's employer registration with the IMSS (Disposiciones de la STPS, Cuarta II): the one its work centers use
 * unless a center has its own. Optional, since the Cuarta asks for the RFC or this; a letter and ten digits. Nullable, so
 * the code of the previous release keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('employer_registration')->nullable();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_employer_registration_format CHECK (employer_registration ~ '^[A-Z][0-9]{10}$')");
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn('employer_registration');
        });
    }
};
