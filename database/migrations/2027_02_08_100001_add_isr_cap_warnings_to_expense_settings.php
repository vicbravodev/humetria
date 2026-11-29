<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: whether accounting is told of the caps of the LISR (the daily food and car of art. 28, fr. V, and the meals in a
 * restaurant of fr. XX) beside each invoice; on unless the company turns it off (decisión de Victor, 2026-11-29).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_settings', function (Blueprint $table) {
            $table->boolean('isr_cap_warnings')->default(true);
        });
    }

    public function down(): void
    {
        Schema::table('expense_settings', function (Blueprint $table) {
            $table->dropColumn('isr_cap_warnings');
        });
    }
};
