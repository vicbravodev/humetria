<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: whether RH lets a QR screen take marks with a badge and a PIN («Permitir marcar aquí con gafete y PIN»,
 * criterio 4.2, enmienda C). Off by default: every screen of today keeps only showing the code. Backwards compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->boolean('may_punch')->default(false);
        });
    }

    public function down(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->dropColumn('may_punch');
        });
    }
};
