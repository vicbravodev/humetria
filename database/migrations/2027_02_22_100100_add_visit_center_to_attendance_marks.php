<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A mark taken at a center enabled for the person (criterio 4.2, enmienda B) keeps that center: «De visita», information and
 * not a warning, unlike `away_center_id` («fuera de su centro»), so a mark is one or the other, never both. The delivery of a
 * mark made without a connection keeps it too. Backwards compatible: nullable columns, and the marks stay append-only (adding a
 * column rewrites no row through the trigger).
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['attendance_marks', 'attendance_offline_marks'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('visit_center_id')->nullable();

                $table->foreign(['visit_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            });

            DB::statement("ALTER TABLE {$name} ADD CONSTRAINT {$name}_visit_or_away CHECK (visit_center_id IS NULL OR away_center_id IS NULL)");
        }
    }

    public function down(): void
    {
        foreach (['attendance_marks', 'attendance_offline_marks'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['visit_center_id', 'tenant_id']);
                $table->dropColumn('visit_center_id');
            });
        }
    }
};
