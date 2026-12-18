<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada: every answer about a week, kept (criterio 5.4, Disposiciones de la STPS: Séptima III y Novena). The
 * row of attendance_weekly_confirmations is only the current state and is cleared when the week goes back to pending; this
 * table keeps each confirmation, dispute, resolution and reopening, with who signed it (a key, a badge or an acta), the
 * version of the week read and the person's reason or RH's note. Insert-only; the order is `seq` (a bigserial). The demo
 * company's rows may be deleted, as the marks' (2027_01_19_100000_let_the_demo_company_be_wiped).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_week_answers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->date('week_start');
            $table->string('event', 9);
            $table->uuid('credential_id')->nullable();
            $table->uuid('badge_id')->nullable();
            // The acta of the answer, in the Signatures module: no foreign key to another module's table.
            $table->uuid('signature_id')->nullable();
            $table->char('digest', 64)->nullable();
            $table->text('reason')->nullable();
            $table->text('note')->nullable();
            $table->foreignId('resolved_by')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('created_at')->useCurrent();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['credential_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('worker_credentials')->restrictOnDelete();
            $table->foreign(['badge_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('worker_badges')->restrictOnDelete();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE attendance_week_answers ADD COLUMN seq bigserial NOT NULL;

            CREATE INDEX attendance_week_answers_tenant_id_employee_id_week_start_seq_index ON attendance_week_answers (tenant_id, employee_id, week_start, seq);

            ALTER TABLE attendance_week_answers
                ADD CONSTRAINT attendance_week_answers_week_start_monday CHECK (extract(isodow from week_start) = 1),
                ADD CONSTRAINT attendance_week_answers_event_known CHECK (event IN ('confirmed', 'disputed', 'resolved', 'reopened')),
                ADD CONSTRAINT attendance_week_answers_shape CHECK (
                    (event = 'confirmed' AND num_nonnulls(credential_id, badge_id, signature_id) = 1 AND digest ~ '^[0-9a-f]{64}$' AND reason IS NULL AND note IS NULL AND resolved_by IS NULL)
                    OR (event = 'disputed' AND num_nonnulls(credential_id, badge_id, signature_id) = 1 AND digest ~ '^[0-9a-f]{64}$' AND btrim(reason) <> '' AND note IS NULL AND resolved_by IS NULL)
                    OR (event = 'resolved' AND num_nonnulls(credential_id, badge_id, signature_id) = 0 AND digest IS NULL AND reason IS NULL AND btrim(note) <> '' AND resolved_by IS NOT NULL)
                    OR (event = 'reopened' AND num_nonnulls(credential_id, badge_id, signature_id) = 0 AND digest IS NULL AND reason IS NULL AND note IS NULL AND resolved_by IS NULL)
                );

            CREATE OR REPLACE FUNCTION attendance_week_answers_insert_only() RETURNS trigger AS $$
            BEGIN
                IF TG_OP = 'DELETE' THEN
                    IF EXISTS (SELECT 1 FROM tenants WHERE id = OLD.tenant_id AND is_demo) THEN
                        RETURN OLD;
                    END IF;
                END IF;

                RAISE EXCEPTION 'attendance_week_answers is insert-only';
            END;
            $$ LANGUAGE plpgsql;

            CREATE TRIGGER attendance_week_answers_no_update_delete
                BEFORE UPDATE OR DELETE ON attendance_week_answers
                FOR EACH ROW EXECUTE FUNCTION attendance_week_answers_insert_only();

            CREATE TRIGGER attendance_week_answers_no_truncate
                BEFORE TRUNCATE ON attendance_week_answers
                FOR EACH STATEMENT EXECUTE FUNCTION attendance_week_answers_insert_only();
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_week_answers');
        DB::unprepared('DROP FUNCTION IF EXISTS attendance_week_answers_insert_only()');
    }
};
