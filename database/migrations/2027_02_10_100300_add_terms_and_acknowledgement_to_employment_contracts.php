<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What RH writes on the contract of art. 25 LFT where the accepted offer says nothing (or there was no offer): the contract
 * and its end (fr. II), its probation (art. 39-A: up to 30 days, 180 for management or a specialist), the services (III),
 * the working day (V), the salary (VI) and the day and place of payment (VII). Each one null means «what the offer says».
 * And the person's acknowledgement in their portal: the key that signed it, when, and the SHA-256 of the contract they read.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->string('contract_type', 20)->nullable();
            $table->date('ends_on')->nullable();
            $table->unsignedSmallInteger('probation_days')->nullable();
            $table->boolean('management_or_specialist')->nullable();
            $table->text('services')->nullable();
            $table->text('schedule')->nullable();
            $table->unsignedBigInteger('salary_cents')->nullable();
            $table->string('salary_unit', 5)->nullable();
            $table->string('pay_day', 200)->nullable();
            $table->string('pay_place', 200)->nullable();
            $table->uuid('acknowledged_credential_id')->nullable();
            $table->timestampTz('acknowledged_at')->nullable();
            $table->char('acknowledged_sha256', 64)->nullable();
        });
        DB::statement("ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_type_check CHECK (contract_type IS NULL OR contract_type IN ('indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training'))");
        DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_probation_check CHECK (probation_days IS NULL OR probation_days <= 180)');
        DB::statement("ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_salary_check CHECK ((salary_cents IS NULL) = (salary_unit IS NULL) AND (salary_cents IS NULL OR salary_cents > 0) AND (salary_unit IS NULL OR salary_unit IN ('HOUR', 'DAY', 'WEEK', 'MONTH', 'YEAR')))");
        DB::statement('ALTER TABLE employment_contracts ADD CONSTRAINT employment_contracts_acknowledgement_check CHECK ((acknowledged_at IS NULL) = (acknowledged_credential_id IS NULL) AND (acknowledged_at IS NULL) = (acknowledged_sha256 IS NULL))');
    }

    public function down(): void
    {
        Schema::table('employment_contracts', function (Blueprint $table) {
            $table->dropColumn(['contract_type', 'ends_on', 'probation_days', 'management_or_specialist', 'services', 'schedule', 'salary_cents', 'salary_unit', 'pay_day', 'pay_place',
                'acknowledged_credential_id', 'acknowledged_at', 'acknowledged_sha256']);
        });
    }
};
