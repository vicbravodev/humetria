<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * The position of a mark (coordinates, precision, distance and zone, criterio 3.4) is a personal datum kept only for the
 * company's retention (criterio 7.1); its time, type, method, center and correction are evidence and stay. The marks stay
 * append-only (criterio 5.4) with one exception, checked by the database itself, not by the code that asks: an UPDATE goes
 * through only when it leaves the five position columns empty, changes no other column, and the mark was received at least
 * the company's `retention_months` ago (12 while it has no policy, the policy table's default). Anything else, a DELETE of
 * a real company's mark or a TRUNCATE is refused as before; the demo company can still be wiped
 * (2027_01_19_100000_let_the_demo_company_be_wiped).
 *
 * The partial index finds the marks that still have a position, company by company, oldest first: a mark leaves it once
 * its position is gone, so the nightly pass reads only what it still has to clear.
 */
return new class extends Migration
{
    private const string DEMO_MAY_DELETE = <<<'SQL'
        IF TG_OP = 'DELETE' THEN
            IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                RETURN OLD;
            END IF;
        END IF;
    SQL;

    private const string POSITION_MAY_BE_FORGOTTEN = <<<'SQL'
        IF TG_OP = 'UPDATE'
            AND NEW.latitude IS NULL AND NEW.longitude IS NULL AND NEW.accuracy_m IS NULL AND NEW.distance_m IS NULL AND NEW.zone_id IS NULL
            AND (to_jsonb(NEW) - ARRAY['latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone_id'])
                = (to_jsonb(OLD) - ARRAY['latitude', 'longitude', 'accuracy_m', 'distance_m', 'zone_id'])
            AND OLD.created_at <= now() - make_interval(months => COALESCE(
                (SELECT retention_months FROM attendance_policies WHERE tenant_id = OLD.tenant_id), 12
            )) THEN
            RETURN NEW;
        END IF;
    SQL;

    private const string REFUSE = "RAISE EXCEPTION 'attendance_marks is append-only';";

    public function up(): void
    {
        $this->replace(self::DEMO_MAY_DELETE."\n".self::POSITION_MAY_BE_FORGOTTEN."\n".self::REFUSE);

        DB::statement(<<<'SQL'
            CREATE INDEX attendance_marks_located_index ON attendance_marks (tenant_id, created_at)
                WHERE latitude IS NOT NULL OR longitude IS NOT NULL OR accuracy_m IS NOT NULL OR distance_m IS NOT NULL OR zone_id IS NOT NULL
        SQL);
    }

    public function down(): void
    {
        DB::statement('DROP INDEX IF EXISTS attendance_marks_located_index');
        $this->replace(self::DEMO_MAY_DELETE."\n".self::REFUSE);
    }

    /** @param  literal-string  $body */
    private function replace(string $body): void
    {
        DB::unprepared("CREATE OR REPLACE FUNCTION attendance_marks_append_only() RETURNS trigger LANGUAGE plpgsql AS \$\$\nBEGIN\n{$body}\nEND;\n\$\$");
    }
};
