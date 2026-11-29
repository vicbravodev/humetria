<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: a person was told their local day (`date`) was left with no exit. The nightly close runs every 15 minutes per
 * center and keeps no state, so the unique pair is what keeps it to one notice per person and day. Ids and a date only.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_missing_exit_notices', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->date('date');
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['employee_id', 'date']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_missing_exit_notices');
    }
};
