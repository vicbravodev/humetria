<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: the PDF of the report for the authority (Disposiciones de la STPS, Séptima V), prepared in the
 * background for whoever asked, of one center and a period. Ready, it keeps its file for 24 hours with its folio, pages and
 * the digest of its data; then the hourly purge deletes the file and the row. Never a person: only the center and dates.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_report_pdfs', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('work_center_id');
            $table->foreignId('requested_by')->constrained('users')->cascadeOnDelete();
            $table->date('from');
            $table->date('to');
            $table->string('status', 9);
            $table->string('folio', 20)->nullable();
            $table->unsignedInteger('pages')->nullable();
            $table->char('digest', 64)->nullable();
            $table->string('path')->nullable();
            $table->timestampTz('expires_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
            $table->index(['tenant_id', 'requested_by', 'work_center_id', 'from', 'to']);
            $table->index('expires_at');
        });

        DB::statement(<<<'SQL'
            ALTER TABLE attendance_report_pdfs
                ADD CONSTRAINT attendance_report_pdfs_period CHECK ("to" >= "from"),
                ADD CONSTRAINT attendance_report_pdfs_status_known CHECK (status IN ('preparing', 'ready', 'failed')),
                ADD CONSTRAINT attendance_report_pdfs_ready_shape CHECK (
                    (status = 'ready' AND folio IS NOT NULL AND pages > 0 AND digest ~ '^[0-9a-f]{64}$' AND path IS NOT NULL AND expires_at IS NOT NULL)
                    OR (status <> 'ready' AND folio IS NULL AND pages IS NULL AND digest IS NULL AND path IS NULL AND expires_at IS NULL)
                )
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_report_pdfs');
    }
};
