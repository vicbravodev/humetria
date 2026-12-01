<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The last notice that a company's access is about to end (WarnAccessEnding): the end it was about and the mark it was sent at
 * (7 or 1 days before), so each mark of each date goes out once.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->timestampTz('access_ending_noticed_for')->nullable();
            $table->unsignedSmallInteger('access_ending_noticed_days')->nullable();
        });

        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_access_ending_notice_whole CHECK ((access_ending_noticed_for IS NULL) = (access_ending_noticed_days IS NULL))');
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['access_ending_noticed_for', 'access_ending_noticed_days']);
        });
    }
};
