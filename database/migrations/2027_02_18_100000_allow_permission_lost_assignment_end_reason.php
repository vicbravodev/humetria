<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Quejas: a handler who loses the permission to handle complaints (a new role, a role that changed, a permission taken
 * away) stops holding their cases, so an assignment may now end with the reason `permission_lost`.
 */
return new class extends Migration
{
    public function up(): void
    {
        DB::statement('ALTER TABLE complaint_assignments DROP CONSTRAINT complaint_assignments_end_reason_known');
        DB::statement("ALTER TABLE complaint_assignments ADD CONSTRAINT complaint_assignments_end_reason_known CHECK (end_reason IS NULL OR end_reason IN ('recused', 'handler_ended', 'reassigned', 'member_removed', 'role_conflict', 'permission_lost'))");
    }

    public function down(): void
    {
        DB::statement("UPDATE complaint_assignments SET end_reason = 'handler_ended' WHERE end_reason = 'permission_lost'");
        DB::statement('ALTER TABLE complaint_assignments DROP CONSTRAINT complaint_assignments_end_reason_known');
        DB::statement("ALTER TABLE complaint_assignments ADD CONSTRAINT complaint_assignments_end_reason_known CHECK (end_reason IS NULL OR end_reason IN ('recused', 'handler_ended', 'reassigned', 'member_removed', 'role_conflict'))");
    }
};
