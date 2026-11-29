<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The answer to a request for access carries a link to download the copy, not the copy (R27): only the sha256 of its token,
 * good once for 7 days; sending it again replaces it. And when the email of the answer never left, so «Privacidad» says so.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->char('download_token_hash', 64)->nullable()->unique();
            $table->timestampTz('download_expires_at')->nullable();
            $table->timestampTz('download_used_at')->nullable();
            $table->timestampTz('delivery_failed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->dropColumn(['download_token_hash', 'download_expires_at', 'download_used_at', 'delivery_failed_at']);
        });
    }
};
