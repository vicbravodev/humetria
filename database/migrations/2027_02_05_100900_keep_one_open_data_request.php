<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reclutamiento: one open ARCO request of each kind per candidate. A double tap on «Pedir mis datos» files one request, with
 * one legal clock and one email to whoever answers it.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement("CREATE UNIQUE INDEX data_requests_one_open_per_kind ON data_requests (tenant_id, candidate_id, type) WHERE status = 'open'");
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS data_requests_one_open_per_kind');
    }
};
