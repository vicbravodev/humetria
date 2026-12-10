<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Notifications: where the installed app of a person's phone receives its notices (the token Apple's or Google's push service
 * gave that phone), one per key of the phone. The row is disposable: it goes with the person, with the push service saying the
 * token is gone, when the app gives it up («Salir», «Quitar este teléfono») or when their access is revoked.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('app_push_tokens', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('credential_id', 100);
            $table->string('platform', 10);
            $table->text('token');
            $table->timestampTz('last_success_at', 6)->nullable();
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->cascadeOnDelete();
            $table->unique(['tenant_id', 'token']);
            $table->unique(['tenant_id', 'credential_id']);
            $table->index(['tenant_id', 'employee_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE app_push_tokens
                ADD CONSTRAINT app_push_tokens_platform CHECK (platform IN ('ios', 'android')),
                ADD CONSTRAINT app_push_tokens_token_size CHECK (char_length(token) BETWEEN 32 AND 4096);
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('app_push_tokens');
    }
};
