<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: the rules of overtime (criterios 2.3 and 2.10, v0.16). The company may ask for the authorization of every day
 * with overtime (off by default) and keep an internal weekly cap in whole hours (null: none; at most the legal cap of the
 * year in course, which the request checks). A center may keep its own tolerance (0 to 120 minutes), authorization and cap
 * (0: no cap); null inherits the company's. Backwards compatible: every new column is nullable or has a default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->boolean('overtime_requires_authorization')->default(false);
            $table->unsignedSmallInteger('internal_overtime_cap_hours')->nullable();
        });

        Schema::table('attendance_center_modes', function (Blueprint $table) {
            $table->unsignedSmallInteger('late_tolerance_minutes')->nullable();
            $table->boolean('overtime_requires_authorization')->nullable();
            $table->unsignedSmallInteger('internal_overtime_cap_hours')->nullable();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE attendance_policies
                ADD CONSTRAINT attendance_policies_internal_overtime_cap_positive CHECK (internal_overtime_cap_hours > 0);
            ALTER TABLE attendance_center_modes
                ADD CONSTRAINT attendance_center_modes_late_tolerance_range CHECK (late_tolerance_minutes BETWEEN 0 AND 120),
                ADD CONSTRAINT attendance_center_modes_internal_overtime_cap_known CHECK (internal_overtime_cap_hours >= 0);
        SQL);
    }

    public function down(): void
    {
        Schema::table('attendance_center_modes', function (Blueprint $table) {
            $table->dropColumn(['late_tolerance_minutes', 'overtime_requires_authorization', 'internal_overtime_cap_hours']);
        });

        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->dropColumn(['overtime_requires_authorization', 'internal_overtime_cap_hours']);
        });
    }
};
