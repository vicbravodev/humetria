<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the candidate was asked to renew their consent to the talent pool, 30 days before it ends: once per consent. Renewing
 * writes a new consent row, so its own reminder comes again before it ends.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('candidate_consents', function (Blueprint $table) {
            $table->timestampTz('renewal_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('candidate_consents', function (Blueprint $table) {
            $table->dropColumn('renewal_reminded_at');
        });
    }
};
