<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The notice topics a person turned off on WhatsApp: one row per muted topic, none for the rest. A mute does not outlive the person.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_notice_mutes', function (Blueprint $table): void {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained('tenants')->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('topic', 30);
            $table->timestampTz('created_at');

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->cascadeOnDelete();
            $table->unique(['tenant_id', 'employee_id', 'topic']);
        });

        DB::statement("ALTER TABLE worker_notice_mutes ADD CONSTRAINT worker_notice_mutes_topic_mutable CHECK (topic IN ('attendance', 'leave', 'expenses', 'survey_results'))");
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_notice_mutes');
    }
};
