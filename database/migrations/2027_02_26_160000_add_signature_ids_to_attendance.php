<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada and the actas (spec «Firma por documento» §7 and §8): the acceptance of the agreement and the answer to a
 * week keep the id of the acta the person signed, without a foreign key to the table of another module. Each is signed by
 * exactly one of a key or a badge (before the actas, and still the week answered at the tablet) or an acta, never none. The
 * week's column names the acta of its latest answer; the earlier ones stay in the actas with the same kind and reference, and a
 * week back to pending carries none. Backwards compatible: every row of today passes the new checks.
 */
return new class extends Migration
{
    private const string ANSWER_BEFORE = <<<'SQL'
        (status = 'pending' AND confirmed_at IS NULL AND credential_id IS NULL AND badge_id IS NULL AND digest IS NULL AND (
            (disputed_at IS NULL AND reason IS NULL AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
            OR (disputed_at IS NOT NULL AND btrim(reason) <> '' AND btrim(resolution_note) <> '' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL)
        ))
        OR (status = 'confirmed' AND confirmed_at IS NOT NULL AND disputed_at IS NULL AND reason IS NULL AND num_nonnulls(credential_id, badge_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
        OR (status = 'disputed' AND confirmed_at IS NULL AND disputed_at IS NOT NULL AND btrim(reason) <> '' AND num_nonnulls(credential_id, badge_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
    SQL;

    private const string ANSWER = <<<'SQL'
        (status = 'pending' AND confirmed_at IS NULL AND credential_id IS NULL AND badge_id IS NULL AND signature_id IS NULL AND digest IS NULL AND (
            (disputed_at IS NULL AND reason IS NULL AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
            OR (disputed_at IS NOT NULL AND btrim(reason) <> '' AND btrim(resolution_note) <> '' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL)
        ))
        OR (status = 'confirmed' AND confirmed_at IS NOT NULL AND disputed_at IS NULL AND reason IS NULL AND num_nonnulls(credential_id, badge_id, signature_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
        OR (status = 'disputed' AND confirmed_at IS NULL AND disputed_at IS NOT NULL AND btrim(reason) <> '' AND num_nonnulls(credential_id, badge_id, signature_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
    SQL;

    public function up(): void
    {
        foreach (['attendance_agreement_acceptances', 'attendance_weekly_confirmations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('signature_id')->nullable()->unique();
            });
        }

        DB::unprepared('
            ALTER TABLE attendance_agreement_acceptances
                DROP CONSTRAINT attendance_agreement_acceptances_key_or_badge,
                ADD CONSTRAINT attendance_agreement_acceptances_key_or_badge CHECK (num_nonnulls(credential_id, badge_id, signature_id) = 1);
            ALTER TABLE attendance_weekly_confirmations
                DROP CONSTRAINT attendance_weekly_confirmations_status_consistent,
                ADD CONSTRAINT attendance_weekly_confirmations_status_consistent CHECK ('.self::ANSWER.');
        ');
    }

    public function down(): void
    {
        DB::unprepared('
            ALTER TABLE attendance_weekly_confirmations
                DROP CONSTRAINT attendance_weekly_confirmations_status_consistent,
                ADD CONSTRAINT attendance_weekly_confirmations_status_consistent CHECK ('.self::ANSWER_BEFORE.');
            ALTER TABLE attendance_agreement_acceptances
                DROP CONSTRAINT attendance_agreement_acceptances_key_or_badge,
                ADD CONSTRAINT attendance_agreement_acceptances_key_or_badge CHECK (num_nonnulls(credential_id, badge_id) = 1);
        ');

        foreach (['attendance_weekly_confirmations', 'attendance_agreement_acceptances'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropColumn('signature_id');
            });
        }
    }
};
