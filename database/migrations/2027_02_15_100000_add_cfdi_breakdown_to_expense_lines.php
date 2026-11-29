<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gastos: what an invoice says beyond who issued it, to whom and for how much (its taxes, how it was paid, its use, its
 * concepts and the airline complement, investigación §5.a), kept with its line as the reader read it, in whole cents and
 * millionths. It goes with the invoice: a line without one keeps none.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_lines
                ADD COLUMN cfdi jsonb,
                ADD CONSTRAINT expense_lines_cfdi_with_its_invoice CHECK (cfdi IS NULL OR (cfdi_uuid IS NOT NULL AND jsonb_typeof(cfdi) = 'object'));
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE expense_lines DROP COLUMN cfdi');
    }
};
