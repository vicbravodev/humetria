<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * When the candidate was reminded of an interview the day before (cleared when it moves) and of an offer about to run out
 * (C-20): each once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('interviews', function (Blueprint $table): void {
            $table->timestampTz('reminded_at')->nullable();
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->timestampTz('expiry_reminded_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('interviews', function (Blueprint $table): void {
            $table->dropColumn('reminded_at');
        });

        Schema::table('offers', function (Blueprint $table): void {
            $table->dropColumn('expiry_reminded_at');
        });
    }
};
