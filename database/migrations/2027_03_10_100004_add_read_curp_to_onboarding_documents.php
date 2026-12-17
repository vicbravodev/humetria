<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The CURP read from the PDF of a file's «CURP» document (Disposiciones de la STPS, Cuarta III), encrypted: RH saves it as
 * the person's with a click and «Mi ingreso» writes it for them. Nullable, so the code of the previous release keeps working.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onboarding_documents', function (Blueprint $table) {
            $table->text('read_curp')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('onboarding_documents', function (Blueprint $table) {
            $table->dropColumn('read_curp');
        });
    }
};
