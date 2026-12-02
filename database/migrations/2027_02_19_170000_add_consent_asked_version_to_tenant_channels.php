<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * The version of the WhatsApp words the owner was last mailed to accept again (AskOwnersToReaccept): claimed in one
 * statement before the mail, so two runs never mail twice for the same version, and given back if the mail cannot be queued.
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
