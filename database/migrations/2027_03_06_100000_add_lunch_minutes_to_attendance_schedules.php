<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: the optional lunch RH agrees for each working day of a schedule (criterio 2.6, «Comida»), apart from
 * the minutes of work: its minutes (0 for none, 4 h the most) and how it counts (LunchRule), both null where RH set none. A
 * discontinuous day has more than an hour of lunch. With the start time it lets the person's app say when their day should
 * end; it changes nothing that is counted yet. A schedule without it behaves as before.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_schedules', function (Blueprint $table) {
            $table->unsignedSmallInteger('lunch_minutes')->nullable();
            $table->string('lunch_rule', 20)->nullable();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE attendance_schedules
                ADD CONSTRAINT attendance_schedules_lunch_minutes_range CHECK (lunch_minutes BETWEEN 0 AND 240),
                ADD CONSTRAINT attendance_schedules_lunch_rule_valid CHECK (
                    (lunch_minutes IS NULL) = (lunch_rule IS NULL)
                    AND (lunch_rule IS NULL OR lunch_rule IN ('continuous', 'on_site', 'discontinuous'))
                    AND (lunch_rule IS DISTINCT FROM 'discontinuous' OR lunch_minutes > 60)
                );
        SQL);
    }

    public function down(): void
    {
        Schema::table('attendance_schedules', function (Blueprint $table) {
            $table->dropColumn(['lunch_minutes', 'lunch_rule']);
        });
    }
};
