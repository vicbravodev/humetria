<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Sending an offer brings its application to the offer stage, and the history says so with its own event (`offer`). An
 * application has at most one offer in play (draft, waiting for approval, approved or sent) and at most one accepted: a new
 * version replaces the one before. The letter RH attaches when it records the answer by hand is a file of the candidate.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn', 'offer'))");

        Schema::table('candidate_files', function (Blueprint $table) {
            $table->unique(['id', 'tenant_id']);
        });
        Schema::table('offers', function (Blueprint $table) {
            $table->uuid('signed_letter_file_id')->nullable();
        });
        // Erasing the candidate (retention) takes the letter with it; the offer keeps that it was answered.
        DB::statement('ALTER TABLE offers ADD CONSTRAINT offers_signed_letter_of_the_company FOREIGN KEY (signed_letter_file_id, tenant_id)
            REFERENCES candidate_files (id, tenant_id) ON DELETE SET NULL (signed_letter_file_id)');

        DB::statement("CREATE UNIQUE INDEX offers_one_in_play ON offers (application_id) WHERE status IN ('draft', 'pending_approval', 'approved', 'sent')");
        DB::statement("CREATE UNIQUE INDEX offers_one_accepted ON offers (application_id) WHERE status = 'accepted'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX offers_one_accepted');
        DB::statement('DROP INDEX offers_one_in_play');

        DB::statement('ALTER TABLE offers DROP CONSTRAINT offers_signed_letter_of_the_company');
        Schema::table('offers', function (Blueprint $table) {
            $table->dropColumn('signed_letter_file_id');
        });
        Schema::table('candidate_files', function (Blueprint $table) {
            $table->dropUnique(['id', 'tenant_id']);
        });

        DB::statement('ALTER TABLE stage_transitions DROP CONSTRAINT stage_transitions_event_known');
        DB::statement("ALTER TABLE stage_transitions ADD CONSTRAINT stage_transitions_event_known CHECK (event IN ('applied', 'moved', 'rejected', 'restored', 'withdrawn'))");
    }
};
