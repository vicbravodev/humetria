<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * How a company's emails reach its people: the name in their inbox (null: its trade name) and the address their replies go
 * to, used only once someone opened the link sent to it (`reply_to_confirmed_at`).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->string('mail_sender_name', 80)->nullable();
            $table->string('reply_to', 254)->nullable();
            $table->timestampTz('reply_to_confirmed_at')->nullable();
        });

        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_mail_sender_name_length CHECK (mail_sender_name IS NULL OR char_length(mail_sender_name) BETWEEN 1 AND 80)');
        DB::statement('ALTER TABLE tenants ADD CONSTRAINT tenants_reply_to_confirmed_has_address CHECK (reply_to_confirmed_at IS NULL OR reply_to IS NOT NULL)');
    }

    public function down(): void
    {
        Schema::table('tenants', function (Blueprint $table) {
            $table->dropColumn(['mail_sender_name', 'reply_to', 'reply_to_confirmed_at']);
        });
    }
};
