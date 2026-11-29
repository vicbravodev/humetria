<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The exact text the person acknowledged, encrypted (a ciphertext, so text), and whether a change RH made to the terms
 * left that acknowledgement outdated. Only RH's change outdates it: a center's address or a job title edited elsewhere does
 * not undo what the person read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->text('acknowledged_text')->nullable();
            $table->boolean('acknowledgement_outdated')->default(false);
        });
        DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_acknowledged_text_check CHECK ((acknowledged_at IS NULL) = (acknowledged_text IS NULL) AND (acknowledged_at IS NOT NULL OR NOT acknowledgement_outdated))');
    }

    public function down(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->dropColumn(['acknowledged_text', 'acknowledgement_outdated']);
        });
    }
};
