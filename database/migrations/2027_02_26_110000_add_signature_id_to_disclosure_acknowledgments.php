<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The acta of a signed acknowledgment of the policy (spec «Firma por documento» §7): the id of the signature the person gave,
 * with their key or at the tablet, without a foreign key to the table of another module. Null with a confirmation is a
 * confirmation without a signature (by code, as before) or the paper recorded by RH; only the person's own channel has one,
 * and an acta acknowledges one request.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disclosure_acknowledgments', function (Blueprint $table) {
            $table->uuid('signature_id')->nullable()->unique();
        });

        DB::statement("ALTER TABLE disclosure_acknowledgments ADD CONSTRAINT disclosure_acknowledgments_signature_from_portal CHECK (signature_id IS NULL OR COALESCE(channel = 'portal', false))");
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE disclosure_acknowledgments DROP CONSTRAINT disclosure_acknowledgments_signature_from_portal');

        Schema::table('disclosure_acknowledgments', function (Blueprint $table) {
            $table->dropColumn('signature_id');
        });
    }
};
