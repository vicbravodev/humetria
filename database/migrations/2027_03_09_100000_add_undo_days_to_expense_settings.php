<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: the business days accounting has to undo one of its decisions (C-29), counted from the day it decided; null, the
 * default, is no limit (decisión de Victor, 2026-12-14). Nullable, so the code running before it reads every row the same.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_settings', function (Blueprint $table) {
            $table->smallInteger('undo_days')->nullable();
        });

        DB::statement('ALTER TABLE expense_settings ADD CONSTRAINT expense_settings_undo_days_range CHECK (undo_days IS NULL OR undo_days BETWEEN 1 AND 365)');
    }

    public function down(): void
    {
        Schema::table('expense_settings', function (Blueprint $table) {
            $table->dropColumn('undo_days');
        });
    }
};
