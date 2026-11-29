<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The sources the platform itself looks up (the careers page, an internal application) carry a key, so neither a rename
 * nor an archive by the company loses them: one of each per company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->string('system_key', 20)->nullable();
            $table->unique(['tenant_id', 'system_key']);
        });
        DB::statement("ALTER TABLE sources ADD CONSTRAINT sources_system_key_known CHECK (system_key IN ('careers_page', 'internal_candidate'))");
    }

    public function down(): void
    {
        Schema::table('sources', function (Blueprint $table) {
            $table->dropUnique(['tenant_id', 'system_key']);
            $table->dropColumn('system_key');
        });
    }
};
