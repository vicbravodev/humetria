<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leave: the working days a request counted when it was made, one date each (criterio C-04). A departure that shortens it
 * keeps the ones up to that day, whatever the holidays or the week became since (criterio C-07). Null on a request made
 * before this column: its days are counted with today's calendar.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE leave_requests
                ADD COLUMN working_dates jsonb,
                ADD CONSTRAINT leave_requests_working_dates_counted CHECK (
                    working_dates IS NULL OR jsonb_array_length(working_dates) = working_days
                );
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE leave_requests DROP CONSTRAINT leave_requests_working_dates_counted, DROP COLUMN working_dates');
    }
};
