<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * «Pedir un cambio al jefe» (ruling R16): RH sends a waiting requisition back with what to change, the manager edits it in
 * their portal and sends it again. The note lives on the requisition, only while it waits for that change.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('requisitions', function (Blueprint $table) {
            $table->text('change_note')->nullable();
            $table->string('status', 17)->default('pending')->change();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE requisitions DROP CONSTRAINT requisitions_status_known;
            ALTER TABLE requisitions
                ADD CONSTRAINT requisitions_status_known CHECK (status IN ('pending', 'changes_requested', 'approved', 'rejected', 'withdrawn')),
                ADD CONSTRAINT requisitions_change_note_while_asked CHECK ((status = 'changes_requested') = (change_note IS NOT NULL));
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE requisitions DROP CONSTRAINT requisitions_change_note_while_asked;
            ALTER TABLE requisitions DROP CONSTRAINT requisitions_status_known;
            ALTER TABLE requisitions ADD CONSTRAINT requisitions_status_known CHECK (status IN ('pending', 'approved', 'rejected', 'withdrawn'));
        SQL);

        Schema::table('requisitions', function (Blueprint $table) {
            $table->string('status', 9)->default('pending')->change();
            $table->dropColumn('change_note');
        });
    }
};
