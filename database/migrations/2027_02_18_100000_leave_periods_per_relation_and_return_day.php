<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leave: whoever comes back with a new hire date starts again from their first year, so a person may have two periods of
 * the same year of service, one of each relation; never two of the same anniversary. And the day a person came back after a
 * settled departure: the anniversaries of the time away are not granted (criterio C-07).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE leave_entitlements
                DROP CONSTRAINT leave_entitlements_one_per_year_of_service,
                ADD CONSTRAINT leave_entitlements_one_per_anniversary UNIQUE (tenant_id, employee_id, anniversary_on);

            ALTER TABLE leave_terminations
                ADD COLUMN returned_on date,
                ADD CONSTRAINT leave_terminations_return_after_settled CHECK (
                    returned_on IS NULL OR (settled_at IS NOT NULL AND returned_on >= terminated_on)
                );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE leave_terminations DROP CONSTRAINT leave_terminations_return_after_settled, DROP COLUMN returned_on;

            ALTER TABLE leave_entitlements
                DROP CONSTRAINT leave_entitlements_one_per_anniversary,
                ADD CONSTRAINT leave_entitlements_one_per_year_of_service UNIQUE (tenant_id, employee_id, years_of_service);
        SQL);
    }
};
