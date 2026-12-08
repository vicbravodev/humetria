<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A mark made without a connection may be signed by the phone of the person's app (contract docs/api/jornada.md §4), besides the
 * passkey and the device key of the plan B.
 */
return new class extends Migration
{
    public function up(): void
    {
        $this->signers("'passkey', 'device_key', 'app_key'");
    }

    public function down(): void
    {
        // Fails while a mark signed by the app exists: the deliveries are the record, so they are not deleted here.
        $this->signers("'passkey', 'device_key'");
    }

    private function signers(string $types): void
    {
        DB::statement('ALTER TABLE attendance_offline_marks DROP CONSTRAINT attendance_offline_marks_signer_known');
        DB::statement("ALTER TABLE attendance_offline_marks ADD CONSTRAINT attendance_offline_marks_signer_known CHECK (signer_type IN ({$types}))");
    }
};
