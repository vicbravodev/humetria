<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: the authorization of overtime (criterio 2.10). `attendance_overtime_days` keeps each day a person
 * worked overtime on (as criterio 2.9 counts it) with where it stands; it follows the marks (SyncOvertimeDays) and a day
 * left with no overtime goes. `attendance_overtime_decisions` is what RH decided of a day, with the minutes it decided:
 * insert-only, the one in force is the last by `seq` (a bigserial, deterministic when two rows share `created_at`), and a
 * day row going never takes its decisions with it. The demo company's decisions may be deleted, as in
 * 2027_01_19_100000_let_the_demo_company_be_wiped.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_overtime_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->date('date');
            $table->integer('minutes');
            $table->string('status', 14);
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['tenant_id', 'employee_id', 'date']);
            $table->index(['tenant_id', 'status', 'date']);
        });

        Schema::create('attendance_overtime_decisions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->date('date');
            $table->integer('minutes');
            $table->string('decision', 14);
            $table->text('reason');
            $table->foreignId('decided_by')->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE attendance_overtime_days
                ADD CONSTRAINT attendance_overtime_days_minutes_positive CHECK (minutes > 0),
                ADD CONSTRAINT attendance_overtime_days_status_known CHECK (status IN ('pending', 'authorized', 'not_authorized'));

            ALTER TABLE attendance_overtime_decisions ADD COLUMN seq bigserial NOT NULL;

            CREATE INDEX attendance_overtime_decisions_tenant_id_employee_id_date_seq_index ON attendance_overtime_decisions (tenant_id, employee_id, date, seq);

            ALTER TABLE attendance_overtime_decisions
                ADD CONSTRAINT attendance_overtime_decisions_minutes_positive CHECK (minutes > 0),
                ADD CONSTRAINT attendance_overtime_decisions_decision_known CHECK (decision IN ('authorized', 'not_authorized')),
                ADD CONSTRAINT attendance_overtime_decisions_reason_length CHECK (char_length(btrim(reason)) >= 3 AND char_length(reason) <= 500);

            CREATE OR REPLACE FUNCTION attendance_overtime_decisions_insert_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                        RETURN OLD;
                    END IF;
                END IF;

                RAISE EXCEPTION 'attendance_overtime_decisions is insert-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER attendance_overtime_decisions_no_update_delete
                BEFORE UPDATE OR DELETE ON attendance_overtime_decisions
                FOR EACH ROW EXECUTE FUNCTION attendance_overtime_decisions_insert_only();

            CREATE TRIGGER attendance_overtime_decisions_no_truncate
                BEFORE TRUNCATE ON attendance_overtime_decisions
                FOR EACH STATEMENT EXECUTE FUNCTION attendance_overtime_decisions_insert_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_overtime_decisions');
        Schema::dropIfExists('attendance_overtime_days');
        DB::unprepared('DROP FUNCTION IF EXISTS attendance_overtime_decisions_insert_only()');
    }
};
