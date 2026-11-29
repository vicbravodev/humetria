<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * What the public page of a vacancy tells besides its profile: the schedule, the contract and its probation, the day to
 * day, the benefits, whom the job reports to (a position, never a name), the size of the team and the steps the company
 * adds to its process. All optional: the page hides each section that is empty.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->string('schedule', 120)->nullable();
            $table->string('contract_type', 16)->nullable();
            $table->smallInteger('probation_days')->nullable();
            $table->jsonb('daily_tasks')->default('[]');
            $table->jsonb('benefits')->default('[]');
            $table->string('reports_to', 120)->nullable();
            $table->integer('team_size')->nullable();
            $table->jsonb('extra_steps')->default('[]');
        });
        DB::statement(<<<'SQL'
            ALTER TABLE vacancies
                ADD CONSTRAINT vacancies_contract_type_known CHECK (contract_type IN ('indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training')),
                ADD CONSTRAINT vacancies_probation_days_range CHECK (probation_days BETWEEN 0 AND 180),
                ADD CONSTRAINT vacancies_team_size_positive CHECK (team_size > 0)
            SQL);
    }

    public function down(): void
    {
        Schema::table('vacancies', function (Blueprint $table) {
            $table->dropColumn(['schedule', 'contract_type', 'probation_days', 'daily_tasks', 'benefits', 'reports_to', 'team_size', 'extra_steps']);
        });
    }
};
