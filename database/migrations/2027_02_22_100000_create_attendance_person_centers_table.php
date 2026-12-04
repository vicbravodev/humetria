<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Attendance: the centers a person may also mark in besides their base one (criterio 4.2, enmienda B, v0.13). Up to 3 per
 * person (a slot from 1 to 3), each center once. That the base is not among them is the action's to keep: it lives in
 * Organization. A new table: backwards compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('attendance_person_centers', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->uuid('work_center_id');
            $table->unsignedSmallInteger('slot');
            $table->timestampsTz();

            $table->unique(['employee_id', 'work_center_id']);
            $table->unique(['employee_id', 'slot']);
            $table->index(['tenant_id', 'work_center_id']);
            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
        });

        DB::statement('ALTER TABLE attendance_person_centers ADD CONSTRAINT attendance_person_centers_slot_range CHECK (slot BETWEEN 1 AND 3)');
    }

    public function down(): void
    {
        Schema::dropIfExists('attendance_person_centers');
    }
};
