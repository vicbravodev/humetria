<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Recruitment: a notice to a candidate that goes by WhatsApp, what its message needs when it runs: who, the template and its
 * words. Kept a month (model:prune); gone with the candidate when they are erased.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('recruitment_sent_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('candidate_id');
            $table->string('template');
            $table->jsonb('parameters');
            $table->timestampsTz();

            $table->index('created_at');
            $table->foreign(['candidate_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('candidates')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('recruitment_sent_notices');
    }
};
