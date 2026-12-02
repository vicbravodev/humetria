<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leave: the day a request reached the manager who answers it now (criterio C-18). The business days a manager has before
 * it reaches RH count from it, so a request passed to another manager gives them their own. Until now it was the day it
 * was asked.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE leave_requests ADD COLUMN assigned_on date;
            UPDATE leave_requests SET assigned_on = requested_on;
            ALTER TABLE leave_requests
                ALTER COLUMN assigned_on SET NOT NULL,
                ADD CONSTRAINT leave_requests_assigned_after_asked CHECK (assigned_on >= requested_on);
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('ALTER TABLE leave_requests DROP CONSTRAINT leave_requests_assigned_after_asked, DROP COLUMN assigned_on');
    }
};
