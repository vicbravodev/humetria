<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The actas of Ley Silla (spec «Firma por documento» §7), each by its id, without a foreign key to the table of another
 * module: the assessment the Comisión signed with the account's key (null: signed before there were actas), the person's
 * acknowledgment of its risks (null with a confirmation: a confirmation without a signature), and the certificate that the
 * norm does not apply, signed by whoever declared it (null: not signed yet; declaring again leaves it null).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('risk_assessments', function (Blueprint $table) {
            $table->uuid('signature_id')->nullable()->unique();
        });

        Schema::table('risk_acknowledgments', function (Blueprint $table) {
            $table->uuid('signature_id')->nullable()->unique();
        });

        Schema::table('seating_profiles', function (Blueprint $table) {
            $table->uuid('certificate_signature_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('seating_profiles', function (Blueprint $table) {
            $table->dropColumn('certificate_signature_id');
        });

        Schema::table('risk_acknowledgments', function (Blueprint $table) {
            $table->dropColumn('signature_id');
        });

        Schema::table('risk_assessments', function (Blueprint $table) {
            $table->dropColumn('signature_id');
        });
    }
};
