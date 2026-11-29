<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The CURP fills the person's gender; in «Mi ingreso» they say whether it is right (null while they have not answered, false
 * when RH has to correct it with them).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->boolean('gender_confirmed')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->dropColumn('gender_confirmed');
        });
    }
};
