<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: each decision accounting undid (C-29), with why, who and when, read only by accounting in the history of the
 * panel: the person never sees it nor learns of it. A receipt undone names its line and what it was (accepted or rejected);
 * a release or a rejection names the approval of accounting it undid, which no longer counts. The reason is 5 to 500
 * characters and never reaches the logs. A new table: the code running before it never reads it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_reversals', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('request_id');
            $table->string('kind', 9);
            $table->foreignUuid('line_id')->nullable()->constrained('expense_lines')->restrictOnDelete();
            $table->string('line_status', 8)->nullable();
            $table->foreignUuid('approval_id')->nullable()->constrained('expense_approvals')->restrictOnDelete();
            $table->text('reason');
            $table->foreignId('undone_by_user_id')->constrained('users')->restrictOnDelete();
            $table->timestampTz('decided_at');
            $table->timestampTz('undone_at');
            $table->timestampsTz();

            $table->foreign(['request_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_requests')->restrictOnDelete();
            $table->index(['tenant_id', 'request_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_reversals
                ADD CONSTRAINT expense_reversals_kind_known CHECK (kind IN ('receipt', 'payment', 'return', 'release', 'rejection')),
                ADD CONSTRAINT expense_reversals_receipt_names_its_line CHECK ((kind = 'receipt') = (line_id IS NOT NULL) AND (line_id IS NULL) = (line_status IS NULL)),
                ADD CONSTRAINT expense_reversals_line_was_decided CHECK (line_status IS NULL OR line_status IN ('accepted', 'rejected')),
                ADD CONSTRAINT expense_reversals_step_names_its_approval CHECK ((kind IN ('release', 'rejection')) = (approval_id IS NOT NULL)),
                ADD CONSTRAINT expense_reversals_reason_length CHECK (length(btrim(reason)) BETWEEN 5 AND 500);

            CREATE UNIQUE INDEX expense_reversals_approval_once ON expense_reversals (approval_id) WHERE approval_id IS NOT NULL;
            SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_reversals');
    }
};
