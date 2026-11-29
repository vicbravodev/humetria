<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Gastos: how what was spent was paid (criterio C-27): with the person's money or the advance, as every line was until now,
 * or by the company with its card or its wallet. Only what was spent says it: an estimate is never paid.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE expense_lines
                ADD COLUMN paid_with varchar(16) NOT NULL DEFAULT 'own',
                ADD CONSTRAINT expense_lines_paid_with_known CHECK (paid_with IN ('own', 'company_card', 'company_wallet')),
                ADD CONSTRAINT expense_lines_paid_with_spent CHECK (paid_with = 'own' OR phase = 'actual');
            SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE expense_lines DROP COLUMN paid_with');
    }
};
