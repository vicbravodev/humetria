<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The last «Analizar vacante» of each vacancy: when, and what it found (a phrase of the vacancy with its reason, or a gap).
 * Publishing reads it to warn, without blocking, about a flagged phrase still in the vacancy (R5).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->jsonb('ai_analysis')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->dropColumn('ai_analysis');
        });
    }
};
