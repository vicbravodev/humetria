<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Closing an application cancels whoever had not answered, so nothing queued goes out; those people were still invited. The
 * mark tells them from who was cancelled before (left the company), so the invited count and the protected groups hold
 * after the close. No time: only which of the two.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_invitations', function (Blueprint $table) {
            $table->boolean('cancelled_by_close')->default(false);
        });

        DB::statement('ALTER TABLE survey_invitations ADD CONSTRAINT survey_invitations_closed_is_cancelled CHECK (NOT cancelled_by_close OR (cancelled AND NOT answered))');
    }

    public function down(): void
    {
        Schema::table('survey_invitations', function (Blueprint $table) {
            $table->dropColumn('cancelled_by_close');
        });
    }
};
