<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\SurveyMode;
use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The custom surveys of a company: each with its mode (anonymous or identified, locked at its first launch), the member
 * who made it (null once they leave: whoever has view-all-surveys still sees it), the members it is shared with, and its
 * numbered versions (the sections, questions, rules and fields, frozen when an application of theirs launches).
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('surveys', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->string('mode', 12);
            $table->foreignId('owner_user_id')->nullable()->constrained('users')->nullOnDelete();
            $table->timestampTz('mode_locked_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id'], 'surveys_id_tenant_unique');
            $table->index(['tenant_id', 'owner_user_id']);
        });

        $modes = implode(', ', array_map(fn (SurveyMode $mode): string => "'{$mode->value}'", SurveyMode::cases()));
        DB::statement("ALTER TABLE surveys ADD CONSTRAINT surveys_mode_known CHECK (mode IN ({$modes}))");

        Schema::create('survey_versions', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('survey_id');
            $table->unsignedSmallInteger('number');
            $table->jsonb('definition');
            $table->timestampTz('frozen_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['survey_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('surveys')->cascadeOnDelete();
            $table->unique(['survey_id', 'number']);
            // An application names its version and its survey: this lets the database check the version is the survey's.
            $table->unique(['id', 'survey_id', 'tenant_id'], 'survey_versions_id_survey_tenant_unique');
        });

        Schema::create('survey_shares', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('survey_id');
            $table->foreignId('user_id')->constrained('users')->cascadeOnDelete();

            $table->foreign(['survey_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('surveys')->cascadeOnDelete();
            $table->unique(['survey_id', 'user_id']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('survey_shares');
        Schema::dropIfExists('survey_versions');
        Schema::dropIfExists('surveys');
    }
};
