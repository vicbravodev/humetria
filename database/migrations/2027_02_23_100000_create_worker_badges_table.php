<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * WorkerAccess: the badge of a person who marks at the center's tablet without a phone (criterios 4.2 and 5.5, enmienda C). RH
 * issues it and hands it over; the person chooses a PIN of six digits at the tablet. Only the code's SHA-256 (a random code of 60
 * bits) and the PIN's bcrypt are kept; the PIN is null until the person chooses it. Five wrong PINs lock it 15 minutes. One badge in
 * use per person; a revoked one keeps its row, with why (the marks and signatures made with it point to it). A new table:
 * backwards compatible.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_badges', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->char('code_hash', 64)->unique();
            $table->string('pin_hash')->nullable();
            $table->timestampTz('pin_set_at')->nullable();
            $table->unsignedSmallInteger('failed_attempts')->default(0);
            $table->timestampTz('locked_until')->nullable();
            $table->timestampTz('revoked_at')->nullable();
            $table->string('revoked_reason', 20)->nullable();
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['id', 'tenant_id'], 'worker_badges_id_tenant_unique');
            $table->index(['tenant_id', 'employee_id']);
        });

        DB::unprepared(<<<'SQL'
            ALTER TABLE worker_badges
                ADD CONSTRAINT worker_badges_pin_together CHECK ((pin_hash IS NULL) = (pin_set_at IS NULL)),
                ADD CONSTRAINT worker_badges_attempts_in_range CHECK (failed_attempts BETWEEN 0 AND 5),
                ADD CONSTRAINT worker_badges_revoked_reason_valid CHECK (revoked_reason IN ('reissued', 'revoked_by_hr', 'left_company')),
                ADD CONSTRAINT worker_badges_revoked_together CHECK ((revoked_at IS NULL) = (revoked_reason IS NULL));
            CREATE UNIQUE INDEX worker_badges_one_in_use ON worker_badges (employee_id) WHERE revoked_at IS NULL;
        SQL);
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_badges');
    }
};
