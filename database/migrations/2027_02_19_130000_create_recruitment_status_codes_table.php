<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment: the short address of a company's status page for candidates (`/m/{code}`), for the button of their WhatsApp,
 * whose variable goes only at the end. One per company, so it says nothing of anyone and opens nothing.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_status_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('code', 24)->unique();
            $table->timestampsTz();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_status_codes');
    }
};
