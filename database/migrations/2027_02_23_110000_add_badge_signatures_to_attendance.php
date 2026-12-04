<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Registro de jornada, the center's tablet with a badge and a PIN (criterios 3.4, 4.2, 5.1, 5.2 and 5.3, enmienda C). A mark made
 * there has its own method, `kiosk_badge` (medium evidence), keeps the badge that signed it and the screen it was made at, and no
 * position; it never carries a key. The acceptance of the agreement and the answer to a week are signed by exactly one of a key or
 * a badge. Backwards compatible: nullable columns (adding one rewrites no row through the marks' trigger), the acceptance's key
 * becomes nullable, and every row of today passes the new checks (none has a badge; a correction has neither key nor badge).
 */
return new class extends Migration
{
    private const string METHODS = "'qr_and_geofence', 'geofence', 'qr', 'remote', 'trusted_browser', 'correction', 'field', 'field_unlocated', 'offline_qr', 'offline_declared'";

    private const string ANSWER_BEFORE = <<<'SQL'
        (status = 'pending' AND confirmed_at IS NULL AND credential_id IS NULL AND digest IS NULL AND (
            (disputed_at IS NULL AND reason IS NULL AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
            OR (disputed_at IS NOT NULL AND btrim(reason) <> '' AND btrim(resolution_note) <> '' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL)
        ))
        OR (status = 'confirmed' AND confirmed_at IS NOT NULL AND disputed_at IS NULL AND reason IS NULL AND credential_id IS NOT NULL AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
        OR (status = 'disputed' AND confirmed_at IS NULL AND disputed_at IS NOT NULL AND btrim(reason) <> '' AND credential_id IS NOT NULL AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
    SQL;

    private const string ANSWER = <<<'SQL'
        (status = 'pending' AND confirmed_at IS NULL AND credential_id IS NULL AND badge_id IS NULL AND digest IS NULL AND (
            (disputed_at IS NULL AND reason IS NULL AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
            OR (disputed_at IS NOT NULL AND btrim(reason) <> '' AND btrim(resolution_note) <> '' AND resolved_by IS NOT NULL AND resolved_at IS NOT NULL)
        ))
        OR (status = 'confirmed' AND confirmed_at IS NOT NULL AND disputed_at IS NULL AND reason IS NULL AND num_nonnulls(credential_id, badge_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
        OR (status = 'disputed' AND confirmed_at IS NULL AND disputed_at IS NOT NULL AND btrim(reason) <> '' AND num_nonnulls(credential_id, badge_id) = 1 AND digest IS NOT NULL AND digest ~ '^[0-9a-f]{64}$'
            AND resolution_note IS NULL AND resolved_by IS NULL AND resolved_at IS NULL)
    SQL;

    public function up(): void
    {
        // The screen a mark was made at points to it with its company, as every reference between tables of a company does.
        DB::statement('ALTER TABLE attendance_kiosk_devices ADD CONSTRAINT attendance_kiosk_devices_id_tenant_unique UNIQUE (id, tenant_id)');

        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->uuid('badge_id')->nullable();
            $table->uuid('kiosk_id')->nullable();

            $table->foreign(['badge_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('worker_badges')->restrictOnDelete();
            $table->foreign(['kiosk_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('attendance_kiosk_devices')->restrictOnDelete();
        });

        DB::unprepared('
            ALTER TABLE attendance_marks
                DROP CONSTRAINT attendance_marks_method_known,
                ADD CONSTRAINT attendance_marks_method_known CHECK (method IN ('.self::METHODS.", 'kiosk_badge')),
                ADD CONSTRAINT attendance_marks_key_or_badge CHECK (credential_id IS NULL OR badge_id IS NULL),
                ADD CONSTRAINT attendance_marks_kiosk_complete CHECK (
                    (method = 'kiosk_badge' AND badge_id IS NOT NULL AND kiosk_id IS NOT NULL)
                    OR (method <> 'kiosk_badge' AND badge_id IS NULL AND kiosk_id IS NULL)
                );
        ");

        foreach (['attendance_agreement_acceptances', 'attendance_weekly_confirmations'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->uuid('badge_id')->nullable();

                $table->foreign(['badge_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('worker_badges')->restrictOnDelete();
            });
        }

        DB::unprepared('
            ALTER TABLE attendance_agreement_acceptances
                ALTER COLUMN credential_id DROP NOT NULL,
                ADD CONSTRAINT attendance_agreement_acceptances_key_or_badge CHECK (num_nonnulls(credential_id, badge_id) = 1);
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
                ALTER COLUMN credential_id SET NOT NULL;
        ');

        foreach (['attendance_weekly_confirmations', 'attendance_agreement_acceptances'] as $name) {
            Schema::table($name, function (Blueprint $table) {
                $table->dropForeign(['badge_id', 'tenant_id']);
                $table->dropColumn('badge_id');
            });
        }

        DB::unprepared('
            ALTER TABLE attendance_marks
                DROP CONSTRAINT attendance_marks_kiosk_complete,
                DROP CONSTRAINT attendance_marks_key_or_badge,
                DROP CONSTRAINT attendance_marks_method_known,
                ADD CONSTRAINT attendance_marks_method_known CHECK (method IN ('.self::METHODS.'));
        ');

        Schema::table('attendance_marks', function (Blueprint $table) {
            $table->dropForeign(['badge_id', 'tenant_id']);
            $table->dropForeign(['kiosk_id', 'tenant_id']);
            $table->dropColumn(['badge_id', 'kiosk_id']);
        });

        DB::statement('ALTER TABLE attendance_kiosk_devices DROP CONSTRAINT attendance_kiosk_devices_id_tenant_unique');
    }
};
