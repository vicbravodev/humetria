<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: how a request was settled (C-29), what accounting may undo of it reads it. The requests settled before it are read
 * from what they kept: an overdue resolution, a reimbursement paid, a return confirmed, an advance settled with nothing
 * returned cancelled by the person (CancelRequest keeps 0), and an advance proven to the cent. It only says how a settled
 * request was settled, so the code running before it, which never writes it, breaks no check.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_requests', function (Blueprint $table) {
            $table->string('settled_by')->nullable();
        });

        DB::statement(<<<'SQL'
            UPDATE expense_requests SET settled_by = CASE
                WHEN overdue_resolution IS NOT NULL THEN 'overdue'
                WHEN kind = 'reimbursement' THEN 'paid'
                WHEN returned_cents > 0 THEN 'returned'
                WHEN returned_cents = 0 THEN 'cancelled'
                ELSE 'proven'
            END
            WHERE status = 'settled'
            SQL);

        DB::statement("ALTER TABLE expense_requests ADD CONSTRAINT expense_requests_settled_by_settled CHECK (settled_by IS NULL OR status = 'settled')");
        DB::statement("ALTER TABLE expense_requests ADD CONSTRAINT expense_requests_settled_by_known CHECK (settled_by IS NULL OR settled_by IN ('paid', 'returned', 'proven', 'overdue', 'cancelled'))");
    }

    public function down(): void
    {
        Schema::table('expense_requests', function (Blueprint $table) {
            $table->dropColumn('settled_by');
        });
    }
};
