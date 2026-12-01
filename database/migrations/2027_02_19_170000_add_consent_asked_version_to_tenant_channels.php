<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The version of the WhatsApp words the owner was last mailed to accept again (AskOwnersToReaccept): marked before the mail
 * is queued, so a run again mails no one twice for the same version.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('tenant_channels', function (Blueprint $table): void {
            $table->string('consent_asked_version', 20)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('tenant_channels', function (Blueprint $table): void {
            $table->dropColumn('consent_asked_version');
        });
    }
};
