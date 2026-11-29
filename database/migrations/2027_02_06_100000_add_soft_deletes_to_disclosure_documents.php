<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A discarded draft is kept aside (`deleted_at`) so its notice can undo the discard; only the last one of each kind is kept.
 * A published version is never deleted (its trigger). The rule of one draft at a time counts only the drafts in use.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('disclosure_documents', function (Blueprint $table) {
            $table->softDeletesTz();
        });

        DB::statement('DROP INDEX disclosure_documents_one_draft');
        DB::statement("CREATE UNIQUE INDEX disclosure_documents_one_draft ON disclosure_documents (tenant_id, kind) WHERE status = 'draft' AND deleted_at IS NULL");
    }

    public function down(): void
    {
        DB::statement('DELETE FROM disclosure_documents WHERE deleted_at IS NOT NULL');
        DB::statement('DROP INDEX disclosure_documents_one_draft');
        DB::statement("CREATE UNIQUE INDEX disclosure_documents_one_draft ON disclosure_documents (tenant_id, kind) WHERE status = 'draft'");

        Schema::table('disclosure_documents', function (Blueprint $table) {
            $table->dropSoftDeletesTz();
        });
    }
};
