<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The acknowledgement of the contract is an acta of signature (spec «Firma por documento» §7): the id of the signature the
 * person gave with their key, without a foreign key to the table of another module. The key of an acknowledgement made before
 * the actas stays, and is no longer written: an acknowledgement has exactly one of the two, never none (the contract never takes
 * a confirmation without a signature) and never both.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->uuid('acknowledged_signature_id')->nullable()->unique();
        });

        DB::statement('ALTER TABLE employment_contracts DROP CONSTRAINT employment_contracts_acknowledgement_check');
        DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_acknowledgement_check CHECK ('
            .'(acknowledged_at IS NULL) = (acknowledged_credential_id IS NULL AND acknowledged_signature_id IS NULL)'
            .' AND (acknowledged_credential_id IS NULL OR acknowledged_signature_id IS NULL)'
            .' AND (acknowledged_at IS NULL) = (acknowledged_sha256 IS NULL))');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE employment_contracts DROP CONSTRAINT employment_contracts_acknowledgement_check');

        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->dropColumn('acknowledged_signature_id');
        });

        DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_acknowledgement_check CHECK ((acknowledged_at IS NULL) = (acknowledged_credential_id IS NULL) AND (acknowledged_at IS NULL) = (acknowledged_sha256 IS NULL))');
    }
};
