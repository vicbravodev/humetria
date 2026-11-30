<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reclutamiento: one candidate per person of the company. Now that one can go without an email, the email no longer keeps
 * an employee from turning up twice (one from the portal, one RH added by hand).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('CREATE UNIQUE INDEX candidates_one_per_employee ON candidates (tenant_id, employee_id) WHERE employee_id IS NOT NULL');
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS candidates_one_per_employee');
    }
};
