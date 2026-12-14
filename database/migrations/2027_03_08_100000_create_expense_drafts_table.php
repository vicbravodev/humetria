<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: what a person spent and keeps before asking for it («Por enviar»), in a table of its own, outside the requests:
 * no board, count or CSV ever sees one. Its receipt may wait (it is asked for when the reimbursement is), but what it keeps
 * of an invoice is whole, as in a line, and an invoice or a ticket is in one of them at most within the company. When it is
 * sent, its line keeps its id. `touched_at` is the last time the person changed it, which the 90 days count from; the two
 * marks of the nightly cleanup (the warning to the person, the notice of a person who left) never touch it.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('expense_drafts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->uuid('category_id');
            $table->bigInteger('amount_cents');
            $table->date('spent_on');
            $table->text('description')->nullable();
            // Why it went past the policy, in the person's words: never to the logs.
            $table->text('overrun_reason')->nullable();
            $table->boolean('exceeds_policy')->default(false);
            $table->boolean('deductible')->default(false);
            $table->uuid('cfdi_uuid')->nullable();
            $table->string('issuer_rfc', 13)->nullable();
            $table->text('issuer_name')->nullable();
            $table->string('receiver_rfc', 13)->nullable();
            $table->bigInteger('cfdi_total_cents')->nullable();
            $table->jsonb('cfdi')->nullable();
            $table->char('receipt_sha256', 64)->nullable();
            $table->string('xml_path')->nullable();
            $table->string('pdf_path')->nullable();
            $table->string('photo_path')->nullable();
            $table->timestampTz('touched_at');
            $table->timestampTz('prune_warned_at')->nullable();
            $table->timestampTz('leave_noticed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['category_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('expense_categories')->restrictOnDelete();
            $table->index(['tenant_id', 'employee_id', 'created_at']);
            $table->index(['tenant_id', 'touched_at']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_drafts
                ADD CONSTRAINT expense_drafts_amount_positive CHECK (amount_cents > 0),
                ADD CONSTRAINT expense_drafts_cfdi_whole CHECK (
                    (cfdi_uuid IS NULL) = (issuer_rfc IS NULL) AND (cfdi_uuid IS NULL) = (receiver_rfc IS NULL)
                    AND (cfdi_uuid IS NULL) = (cfdi_total_cents IS NULL) AND (cfdi_uuid IS NULL) = (xml_path IS NULL)
                ),
                ADD CONSTRAINT expense_drafts_cfdi_with_its_invoice CHECK (cfdi IS NULL OR (cfdi_uuid IS NOT NULL AND jsonb_typeof(cfdi) = 'object')),
                ADD CONSTRAINT expense_drafts_within_the_invoice CHECK (cfdi_total_cents IS NULL OR amount_cents <= cfdi_total_cents),
                ADD CONSTRAINT expense_drafts_deductible_needs_invoice CHECK (NOT deductible OR cfdi_uuid IS NOT NULL),
                ADD CONSTRAINT expense_drafts_overrun_reason_length CHECK (overrun_reason IS NULL OR length(btrim(overrun_reason)) BETWEEN 1 AND 500);

            CREATE UNIQUE INDEX expense_drafts_cfdi_once ON expense_drafts (tenant_id, cfdi_uuid) WHERE cfdi_uuid IS NOT NULL;
            CREATE UNIQUE INDEX expense_drafts_receipt_once ON expense_drafts (tenant_id, receipt_sha256) WHERE receipt_sha256 IS NOT NULL;
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('expense_drafts');
    }
};
