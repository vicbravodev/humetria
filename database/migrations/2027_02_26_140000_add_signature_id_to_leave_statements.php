<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The acta of a signed annual statement (spec «Firma por documento» §7): the id of the signature the person gave, with their
 * key or at the tablet, without a foreign key to the table of another module. Null with a confirmation is a confirmation
 * without a signature; an acta only goes with a confirmation, and acknowledges one statement.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('leave_statements', function (Blueprint $table) {
            $table->uuid('signature_id')->nullable()->unique();
        });

        DB::statement('ALTER TABLE leave_statements ADD CONSTRAINT leave_statements_signature_acknowledged CHECK (signature_id IS NULL OR acknowledged_at IS NOT NULL)');
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE leave_statements DROP CONSTRAINT leave_statements_signature_acknowledged');

        Schema::table('leave_statements', function (Blueprint $table) {
            $table->dropColumn('signature_id');
        });
    }
};
