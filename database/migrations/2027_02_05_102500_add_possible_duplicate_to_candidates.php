<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The public form proves nothing about who sends it: an application with the email of a known candidate is a new candidate,
 * flagged as a possible duplicate for RH to merge, never written onto the known one. One candidate per email stays true of
 * the rest; the flagged ones are left out of it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidates', function (Blueprint $table): void {
            $table->boolean('possible_duplicate')->default(false);
        });
        DB::statement('DROP INDEX candidates_tenant_email_unique');
        DB::statement('CREATE UNIQUE INDEX candidates_tenant_email_unique ON candidates (tenant_id, lower(email)) WHERE NOT possible_duplicate');
    }

    public function down(): void
    {
        DB::statement('DELETE FROM candidates WHERE possible_duplicate');
        DB::statement('DROP INDEX candidates_tenant_email_unique');
        DB::statement('CREATE UNIQUE INDEX candidates_tenant_email_unique ON candidates (tenant_id, lower(email))');
        Schema::table('candidates', function (Blueprint $table): void {
            $table->dropColumn('possible_duplicate');
        });
    }
};
