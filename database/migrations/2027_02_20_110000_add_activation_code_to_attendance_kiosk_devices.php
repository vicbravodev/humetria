<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: the code of six digits a tablet without a camera types to open its QR screen, instead of its link.
 * Only its HMAC is kept (keyed with the app's key, with the company in it), with when it ends and how many tries its company
 * has spent while it waits. A hash and its end come together; two codes waiting never share a hash.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->char('code_hash', 64)->nullable()->unique();
            $table->timestampTz('code_expires_at')->nullable();
            $table->unsignedSmallInteger('code_tries')->default(0);
        });
        DB::statement('ALTER TABLE attendance_kiosk_devices ADD CONSTRAINT attendance_kiosk_devices_code_ends CHECK ((code_hash IS NULL) = (code_expires_at IS NULL))');
    }

    public function down(): void
    {
        Schema::table('attendance_kiosk_devices', function (Blueprint $table) {
            $table->dropColumn(['code_hash', 'code_expires_at', 'code_tries']);
        });
    }
};
