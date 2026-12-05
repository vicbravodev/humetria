<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The actas of NOM-037 (spec «Firma por documento» §7), each by its id, without a foreign key to the table of another module:
 * the acknowledgement of a document (null with a confirmation in the portal or the panel: a confirmation without a signature;
 * on paper it is RH's record), the person's answer about an item of equipment and their authorization of a visit (null when
 * answered: without a signature), and the certificate that the norm does not apply, signed by whoever declared it (null: not
 * signed yet; declaring again leaves it null). The IP columns stay as they are (designer decision 6); the acta keeps none.
 */
return new class extends Migration
{
    public function up(): void
    {
        foreach (['acknowledgements', 'equipment_items', 'visit_authorizations'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->uuid('signature_id')->nullable()->unique();
            });
        }

        Schema::table('telework_profiles', function (Blueprint $table) {
            $table->uuid('certificate_signature_id')->nullable()->unique();
        });
    }

    public function down(): void
    {
        Schema::table('telework_profiles', function (Blueprint $table) {
            $table->dropColumn('certificate_signature_id');
        });

        foreach (['visit_authorizations', 'equipment_items', 'acknowledgements'] as $table) {
            Schema::table($table, function (Blueprint $table) {
                $table->dropColumn('signature_id');
            });
        }
    }
};
