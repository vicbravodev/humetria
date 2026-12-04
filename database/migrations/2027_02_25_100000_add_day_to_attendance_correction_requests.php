<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The day of the shift each correction request belongs to, so that a day is asked, counted and resolved together. Additive and
 * nullable: code of before writes none, read as the date of the time proposed. The rows there are get theirs: the date, in its
 * own zone, of the last start within the 24 h before the mark corrected (or the time proposed, for one added), or of that
 * mark or time when it opens its day or has no start that near.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_correction_requests', function (Blueprint $table) {
            $table->date('day')->nullable();
            $table->index(['tenant_id', 'employee_id', 'day']);
        });

        DB::unprepared(<<<'SQL'
            UPDATE attendance_correction_requests AS requests SET day = (
                SELECT (coalesce(opening.marked_at, anchor.at) AT TIME ZONE coalesce(opening.timezone, anchor.zone))::date
                FROM (
                    SELECT coalesce(marks.marked_at, requests.proposed_at) AS at, coalesce(marks.timezone, 'America/Mexico_City') AS zone
                    FROM (SELECT 1) AS one
                    LEFT JOIN attendance_marks AS marks ON marks.id = requests.mark_id AND marks.tenant_id = requests.tenant_id
                ) AS anchor
                LEFT JOIN LATERAL (
                    SELECT marked_at, timezone FROM attendance_marks AS starts
                    WHERE starts.tenant_id = requests.tenant_id AND starts.employee_id = requests.employee_id AND starts.type = 'start'
                        AND starts.marked_at <= anchor.at AND starts.marked_at > anchor.at - interval '24 hours'
                    ORDER BY starts.marked_at DESC LIMIT 1
                ) AS opening ON requests.type <> 'start'
            );
        SQL);
    }

    public function down(): void
    {
        Schema::table('attendance_correction_requests', function (Blueprint $table) {
            $table->dropIndex(['tenant_id', 'employee_id', 'day']);
            $table->dropColumn('day');
        });
    }
};
