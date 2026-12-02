<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ingreso: how many times the daily task reminded the person of the documents they owe (at most 2) and when it last did, and
 * when it reminded them of their first day (criterio C-18). Marked before the reminder is queued, so a run again repeats none.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('onboarding_files', function (Blueprint $table): void {
            $table->smallInteger('documents_reminders')->default(0);
            $table->timestampTz('documents_reminded_at')->nullable();
            $table->timestampTz('first_day_reminded_at')->nullable();
        });

        DB::statement('ALTER TABLE onboarding_files ADD CONSTRAINT onboarding_files_documents_reminders_check CHECK (documents_reminders BETWEEN 0 AND 2)');
    }

    public function down(): void
    {
        Schema::table('onboarding_files', function (Blueprint $table): void {
            // The check goes with its column.
            $table->dropColumn(['documents_reminders', 'documents_reminded_at', 'first_day_reminded_at']);
        });
    }
};
