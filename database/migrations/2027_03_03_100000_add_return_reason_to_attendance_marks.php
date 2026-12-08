<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Regresé a trabajar» (criterio 5.2, v0.17): the reason a person wrote for a start after a day closed with its end, from 1 to
 * 500 characters and only on a start. Only the reason is kept: whether a start is a return is computed on the marks in effect.
 * The append-only trigger is untouched: a column added is no row changed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->text('return_reason')->nullable();
        });

        DB::statement("ALTER TABLE attendance_marks ADD CONSTRAINT attendance_marks_return_reason CHECK (return_reason IS NULL OR (type = 'start' AND char_length(return_reason) BETWEEN 1 AND 500))");
    }

    public function down(): void
    {
        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->dropColumn('return_reason');
        });
    }
};
