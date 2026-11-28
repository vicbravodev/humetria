<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reclutamiento: a person of the company without an email can still apply to an internal vacancy from their portal (design
 * §5.1). Only them: a candidate from outside is reached by email, so one without it must be an employee. The unique index on
 * lower(email) lets many go without one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE candidates ALTER COLUMN email DROP NOT NULL;
            ALTER TABLE candidates ADD CONSTRAINT candidates_reachable CHECK (email IS NOT NULL OR employee_id IS NOT NULL);
            SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE candidates DROP CONSTRAINT IF EXISTS candidates_reachable;
            ALTER TABLE candidates ALTER COLUMN email SET NOT NULL;
            SQL);
    }
};
