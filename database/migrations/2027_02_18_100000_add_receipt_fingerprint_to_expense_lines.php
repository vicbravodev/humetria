<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gastos: the fingerprint (SHA-256 of the file as it came) of a receipt without invoice, so the same photo or PDF never
 * proves two live lines of a company, as the UUID of a CFDI never does (auditoría 2026-11-30, money M6).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_lines ADD COLUMN receipt_sha256 char(64);
            CREATE UNIQUE INDEX expense_lines_receipt_once ON expense_lines (tenant_id, receipt_sha256) WHERE receipt_sha256 IS NOT NULL AND voided_at IS NULL;
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE expense_lines DROP COLUMN receipt_sha256');
    }
};
