<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Vacaciones: a start date (hire date or recognized seniority) that changed after periods were granted with the earlier
 * one. RH looks at the person and confirms it: then the periods take the year of service that date gives them (criterio
 * C-21). One per person and start date.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('leave_start_date_reviews', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->date('start_on');
            $table->timestampTz('raised_at')->useCurrent();
            $table->timestampTz('confirmed_at')->nullable();
            $table->foreignId('confirmed_by')->nullable()->constrained('users')->restrictOnDelete();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['tenant_id', 'employee_id', 'start_on']);
        });

        DB::statement('ALTER TABLE leave_start_date_reviews ADD CONSTRAINT leave_start_date_reviews_confirmed_whole CHECK ((confirmed_at IS NULL) = (confirmed_by IS NULL))');
    }

    public function down(): void
    {
        Schema::dropIfExists('leave_start_date_reviews');
    }
};
