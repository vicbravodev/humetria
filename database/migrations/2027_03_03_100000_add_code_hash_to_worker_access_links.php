<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WorkerAccess: the short code of a link RH issues (8 letters and digits, for the app), kept only as its hash like the token.
 * Not unique: a code may repeat that of a link that no longer opens; CreateAccessLink never repeats one that still may.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('worker_access_links', function (Blueprint $table) {
            $table->char('code_hash', 64)->nullable()->index();
        });
    }

    public function down(): void
    {
        Schema::table('worker_access_links', function (Blueprint $table) {
            $table->dropColumn('code_hash');
        });
    }
};
