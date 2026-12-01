<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/** RH revoking one key stops the person's device keys too (RevokeCredential), with the same reason as the key. */
return new class extends Migration
{
    public function up(): void
    {
        DB::unprepared(<<<'SQL'
            ALTER TABLE worker_device_keys
                DROP CONSTRAINT worker_device_keys_revoked_reason_valid,
                ADD CONSTRAINT worker_device_keys_revoked_reason_valid CHECK (revoked_reason IN ('reissued', 'not_me', 'replaced', 'left_company', 'revoked_by_hr'));
        SQL);
    }

    public function down(): void
    {
        // The key stays revoked, since the same moment, under the closest reason the older rule knows: RH ended the access.
        DB::table('worker_device_keys')->where('revoked_reason', 'revoked_by_hr')->update(['revoked_reason' => 'reissued']);

        DB::unprepared(<<<'SQL'
            ALTER TABLE worker_device_keys
                DROP CONSTRAINT worker_device_keys_revoked_reason_valid,
                ADD CONSTRAINT worker_device_keys_revoked_reason_valid CHECK (revoked_reason IN ('reissued', 'not_me', 'replaced', 'left_company'));
        SQL);
    }
};
