<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The STOP of a conversation (`chat`) is kept apart from the opt-outs of the notices: it stops only the conversations, never a
 * company, and it outlives the purge and `messaging:forget` like any opt-out.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('messaging_opt_outs', function (Blueprint $table): void {
            $table->string('scope', 10)->default('notices');
            $table->dropUnique(['tenant_id', 'recipient_hash']);
            $table->unique(['tenant_id', 'recipient_hash', 'scope'])->nullsNotDistinct();
        });

        DB::statement("ALTER TABLE messaging_opt_outs ADD CONSTRAINT messaging_opt_outs_scope_check CHECK (scope IN ('notices', 'chat'))");
        DB::statement("ALTER TABLE messaging_opt_outs ADD CONSTRAINT messaging_opt_outs_chat_check CHECK (scope <> 'chat' OR tenant_id IS NULL)");
    }

    public function down(): void
    {
        DB::table('messaging_opt_outs')->where('scope', 'chat')->delete();
        DB::statement('ALTER TABLE messaging_opt_outs DROP CONSTRAINT messaging_opt_outs_chat_check');
        DB::statement('ALTER TABLE messaging_opt_outs DROP CONSTRAINT messaging_opt_outs_scope_check');

        Schema::table('messaging_opt_outs', function (Blueprint $table): void {
            $table->dropUnique(['tenant_id', 'recipient_hash', 'scope']);
            $table->unique(['tenant_id', 'recipient_hash'])->nullsNotDistinct();
            $table->dropColumn('scope');
        });
    }
};
