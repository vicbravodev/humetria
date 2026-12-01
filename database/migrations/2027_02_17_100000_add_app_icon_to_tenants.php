<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The icon of a company's app (white label): the folder its files live in (SetTenantAppIcon makes them from one square mark),
 * the background behind the mark where phones show no transparency (null: white) and the name under the icon (null: the
 * trade name cut to 12).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('app_icon_path')->nullable();
            $table->string('app_icon_background', 7)->nullable();
            $table->string('app_short_name', 12)->nullable();
        });

        DB::statement("ALTER TABLE tenants ADD CONSTRAINT tenants_app_icon_background_hex CHECK (app_icon_background IS NULL OR app_icon_background ~ '^#[0-9a-f]{6}$')");
        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_app_short_name_length CHECK (app_short_name IS NULL OR char_length(app_short_name) BETWEEN 1 AND 12)');
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['app_icon_path', 'app_icon_background', 'app_short_name']);
        });
    }
};
