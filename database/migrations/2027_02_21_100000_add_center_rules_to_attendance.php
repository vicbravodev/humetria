<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: rules by center (criterio 4.1, v0.13). A center may keep its own rule out of zone, QR on the start and end
 * and QR on the breaks; null inherits the company's. They apply only while the company lets its centers change them
 * (`centers_may_override`, off by default, the owner's to move). Backwards compatible: every new column is nullable or has
 * a default.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_center_modes', function (Blueprint $table) {
            $table->string('out_of_zone', 20)->nullable();
            $table->boolean('require_qr_onsite')->nullable();
            $table->boolean('require_qr_breaks')->nullable();
        });

        DB::statement("ALTER TABLE attendance_center_modes ADD CONSTRAINT attendance_center_modes_out_of_zone_known CHECK (out_of_zone IS NULL OR out_of_zone IN ('block', 'allow_and_flag'))");

        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->boolean('centers_may_override')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_policies', function (Blueprint $table) {
            $table->dropColumn('centers_may_override');
        });

        Schema::table('attendance_center_modes', function (Blueprint $table) {
            $table->dropColumn(['out_of_zone', 'require_qr_onsite', 'require_qr_breaks']);
        });
    }
};
