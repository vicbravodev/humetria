<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Reclutamiento: what a candidate asks to correct, or the use they oppose, in their own words (encrypted by the model). It
 * lives and is erased with its request; an access or an erasure keeps none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->text('details')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->dropColumn('details');
        });
    }
};
