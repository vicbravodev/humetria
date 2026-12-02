<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The nightly close looks for the companies that marked in the last days, across every company (CloseDays::companies): by
 * time, not by company, so it reads only the recent marks instead of the whole table every 15 minutes.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_marks', function (Blueprint $table): void {
            $table->index('marked_at');
        });
    }

    public function down(): void
    {
        Schema::table('attendance_marks', function (Blueprint $table): void {
            $table->dropIndex(['marked_at']);
        });
    }
};
