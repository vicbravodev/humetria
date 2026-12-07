<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * An acta signed with the phone of the app (`app_key`): it keeps the key's id and public key, the person as user handle and the
 * signature, with no relying party nor origin (it is no WebAuthn answer). Only widens the checks: every acta already written
 * still passes them, and the code before it never writes `app_key`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE signatures DROP CONSTRAINT signatures_method_known');
        DB::statement("ALTER TABLE signatures ADD CONSTRAINT signatures_method_known CHECK (method IN ('worker_key', 'app_key', 'account_key', 'badge'))");
        DB::statement('ALTER TABLE signatures DROP CONSTRAINT signatures_evidence_matches_method');
        DB::statement(<<<'SQL'
            ALTER TABLE signatures ADD CONSTRAINT signatures_evidence_matches_method CHECK (
                CASE
                    WHEN method = 'badge'
                        THEN badge_id IS NOT NULL AND assertion IS NULL AND key_rp_id IS NULL AND key_origin IS NULL
                    WHEN method = 'app_key'
                        THEN badge_id IS NULL AND assertion IS NOT NULL AND key_public_key IS NOT NULL AND key_credential_id IS NOT NULL
                            AND key_user_handle IS NOT NULL AND key_rp_id IS NULL AND key_origin IS NULL
                    ELSE badge_id IS NULL AND assertion IS NOT NULL AND key_public_key IS NOT NULL AND key_credential_id IS NOT NULL
                        AND key_rp_id IS NOT NULL AND key_origin IS NOT NULL
                END
            )
        SQL);
    }

    public function down(): void
    {
        DB::statement('ALTER TABLE signatures DROP CONSTRAINT signatures_evidence_matches_method');
        DB::statement(<<<'SQL'
            ALTER TABLE signatures ADD CONSTRAINT signatures_evidence_matches_method CHECK (
                CASE WHEN method = 'badge'
                    THEN badge_id IS NOT NULL AND assertion IS NULL AND key_rp_id IS NULL AND key_origin IS NULL
                    ELSE badge_id IS NULL AND assertion IS NOT NULL AND key_public_key IS NOT NULL AND key_credential_id IS NOT NULL
                        AND key_rp_id IS NOT NULL AND key_origin IS NOT NULL
                END
            )
        SQL);
        DB::statement('ALTER TABLE signatures DROP CONSTRAINT signatures_method_known');
        DB::statement("ALTER TABLE signatures ADD CONSTRAINT signatures_method_known CHECK (method IN ('worker_key', 'account_key', 'badge'))");
    }
};
