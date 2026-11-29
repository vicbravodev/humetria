<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Ingreso: the file of someone who leaves while it is open is cancelled, an end like complete. One file in progress per
 * person: neither a complete nor a cancelled one keeps a rehire from opening a fresh one.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE onboarding_files DROP CONSTRAINT onboarding_files_status_check');
        DB::statement("ALTER TABLE onboarding_files ADD CONSTRAINT onboarding_files_status_check CHECK (status IN ('collecting', 'review', 'complete', 'cancelled'))");
        DB::statement('DROP INDEX onboarding_files_one_open');
        DB::statement("CREATE UNIQUE INDEX onboarding_files_one_open ON onboarding_files (tenant_id, employee_id) WHERE status IN ('collecting', 'review')");
    }

    public function down(): void
    {
        DB::statement("UPDATE onboarding_files SET status = 'collecting' WHERE status = 'cancelled'");
        DB::statement('DROP INDEX onboarding_files_one_open');
        DB::statement("CREATE UNIQUE INDEX onboarding_files_one_open ON onboarding_files (tenant_id, employee_id) WHERE status <> 'complete'");
        DB::statement('ALTER TABLE onboarding_files DROP CONSTRAINT onboarding_files_status_check');
        DB::statement("ALTER TABLE onboarding_files ADD CONSTRAINT onboarding_files_status_check CHECK (status IN ('collecting', 'review', 'complete'))");
    }
};
