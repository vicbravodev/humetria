<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/** The day in Mexico an application was last reminded: RH reminds at most once a day. */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('survey_applications', function (Blueprint $table) {
            $table->date('reminded_on')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('survey_applications', function (Blueprint $table) {
            $table->dropColumn('reminded_on');
        });
    }
};
