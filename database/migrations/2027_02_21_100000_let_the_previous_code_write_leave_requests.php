<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Leave: a promotion that rolls back changes the images, never the schema (docs/operations/despliegue.md §3), so the code
 * of the night before must still write `leave_requests`. It says nothing of `assigned_on`: the request reached its manager
 * the day it was asked. And it cuts a request's `working_days` leaving `working_dates` behind: a list that no longer
 * matches its count is forgotten, and the request is read as one from before the list (criterio C-04).
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            CREATE OR REPLACE FUNCTION leave_requests_fill_unsaid() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'INSERT' THEN
                    NEW.assigned_on := COALESCE(NEW.assigned_on, NEW.requested_on);
                ELSIF NEW.working_days <> OLD.working_days AND NEW.working_dates IS NOT DISTINCT FROM OLD.working_dates THEN
                    NEW.working_dates := NULL;
                END IF;

                RETURN NEW;
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER leave_requests_fill_unsaid BEFORE INSERT OR UPDATE ON leave_requests
                FOR EACH ROW EXECUTE FUNCTION leave_requests_fill_unsaid();
        SQL);
    }

    public function down(): void
    {
        DB::unprepared('DROP TRIGGER leave_requests_fill_unsaid ON leave_requests; DROP FUNCTION leave_requests_fill_unsaid()');
    }
};
