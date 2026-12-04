<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The phone of the app is a key of the person too (criterio 5.1): the marks and the acceptances it signs point to the same
 * table, and every revocation reaches it. One phone in use per person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_credentials', function (Blueprint $table) {
            $table->string('kind', 10)->default('passkey');
            $table->string('platform', 10)->nullable();
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE worker_credentials
                ADD CONSTRAINT worker_credentials_kind_valid CHECK (kind IN ('passkey', 'device')),
                ADD CONSTRAINT worker_credentials_platform_valid CHECK (platform IS NULL OR platform IN ('ios', 'android')),
                ADD CONSTRAINT worker_credentials_platform_of_phones CHECK ((kind = 'device') = (platform IS NOT NULL)),
                DROP CONSTRAINT worker_credentials_revoked_reason_valid,
                ADD CONSTRAINT worker_credentials_revoked_reason_valid CHECK (
                    (revoked_at IS NULL AND revoked_reason IS NULL)
                    OR (revoked_at IS NOT NULL AND (revoked_reason IS NULL OR revoked_reason IN ('reissued', 'revoked_by_hr', 'not_me', 'left_company', 'replaced', 'removed')))
                );
            CREATE UNIQUE INDEX worker_credentials_one_phone_in_use ON worker_credentials (tenant_id, employee_id) WHERE kind = 'device' AND revoked_at IS NULL;
        SQL);
    }

    public function down(): void
    {
        // Without `kind` a phone would read as a passkey: none stays in use.
        DB::table('worker_credentials')->where('kind', 'device')->whereNull('revoked_at')->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);
        DB::table('worker_credentials')->whereIn('revoked_reason', ['replaced', 'removed'])->update(['revoked_reason' => 'revoked_by_hr']);
        DB::unprepared(<<<'SQL'
            DROP INDEX worker_credentials_one_phone_in_use;
            ALTER TABLE worker_credentials
                DROP CONSTRAINT worker_credentials_kind_valid,
                DROP CONSTRAINT worker_credentials_platform_valid,
                DROP CONSTRAINT worker_credentials_platform_of_phones,
                DROP CONSTRAINT worker_credentials_revoked_reason_valid,
                ADD CONSTRAINT worker_credentials_revoked_reason_valid CHECK (
                    (revoked_at IS NULL AND revoked_reason IS NULL)
                    OR (revoked_at IS NOT NULL AND (revoked_reason IS NULL OR revoked_reason IN ('reissued', 'revoked_by_hr', 'not_me', 'left_company')))
                );
        SQL);
        Schema::table('worker_credentials', function (Blueprint $table) {
            $table->dropColumn(['kind', 'platform']);
        });
    }
};
