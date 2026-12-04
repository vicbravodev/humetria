<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: each QR screen has a name RH gives it («Entrada principal»), to tell it apart in the list and when
 * revoking it. Filled, of 1 to 60 characters. The screens issued before take «Pantalla».
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->string('name', 60)->nullable();
        });
        DB::table('attendance_kiosk_devices')->update(['name' => 'Pantalla']);
        DB::statement('ALTER TABLE attendance_kiosk_devices ALTER COLUMN name SET NOT NULL');
        DB::statement("ALTER TABLE attendance_kiosk_devices ADD CONSTRAINT attendance_kiosk_devices_name_filled CHECK (btrim(name) <> '')");
    }

    public function down(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->dropColumn('name');
        });
    }
};
