<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Ingreso (design 2026-11-26-recruitment §7): the company's catalog of the documents a new person hands in, never a
 * pregnancy certificate nor an HIV test (LFT 133 fr. XIV); one onboarding file per person at a time (a rehire opens a new
 * one once the last is complete), its documents, and the data of the art. 25 contract the person captures in their portal.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('document_requirements', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('name', 120);
            $table->boolean('required');
            $table->unsignedSmallInteger('position');
            $table->timestampTz('archived_at')->nullable();
            $table->timestampsTz();

            $table->unique(['id', 'tenant_id']);
        });
        DB::statement('CREATE UNIQUE INDEX document_requirements_tenant_name_unique ON document_requirements (tenant_id, lower(name))');

        Schema::create('onboarding_files', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('employee_id');
            $table->string('status', 10)->default('collecting');
            $table->foreignId('opened_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->timestampTz('completed_at')->nullable();
            $table->timestampsTz();

            $table->foreign(['employee_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('employees')->restrictOnDelete();
            $table->unique(['id', 'tenant_id']);
            $table->index(['tenant_id', 'status']);
        });
        DB::statement("ALTER TABLE onboarding_files ADD CONSTRAINT onboarding_files_status_check CHECK (status IN ('collecting', 'review', 'complete'))");
        DB::statement("ALTER TABLE onboarding_files ADD CONSTRAINT onboarding_files_completed_check CHECK ((status = 'complete') = (completed_at IS NOT NULL))");
        // One file in progress per person: the second «abrir» of the same hire finds the first one.
        DB::statement("CREATE UNIQUE INDEX onboarding_files_one_open ON onboarding_files (tenant_id, employee_id) WHERE status <> 'complete'");

        Schema::create('onboarding_documents', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('onboarding_file_id');
            // Null for what no requirement asked for (the CV of the application). The name and whether it is required are
            // kept as they were when the file opened: renaming or archiving a requirement never rewrites a file.
            $table->uuid('document_requirement_id')->nullable();
            $table->string('name', 120);
            $table->boolean('required');
            $table->unsignedSmallInteger('position');
            $table->string('status', 8)->default('pending');
            $table->string('path', 500)->nullable();
            $table->string('mime', 120)->nullable();
            $table->bigInteger('bytes')->nullable();
            $table->string('original_name', 255)->nullable();
            $table->timestampTz('uploaded_at')->nullable();
            $table->timestampTz('reviewed_at')->nullable();
            $table->foreignId('reviewed_by_user_id')->nullable()->constrained('users')->restrictOnDelete();
            $table->string('rejection_reason', 9)->nullable();
            $table->string('rejection_note', 500)->nullable();
            $table->timestampsTz();

            $table->foreign(['onboarding_file_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('onboarding_files')->cascadeOnDelete();
            $table->foreign(['document_requirement_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('document_requirements')->restrictOnDelete();
            $table->unique(['onboarding_file_id', 'document_requirement_id']);
            $table->unique(['id', 'tenant_id']);
        });
        DB::statement("ALTER TABLE onboarding_documents ADD CONSTRAINT onboarding_documents_status_check CHECK (status IN ('pending', 'uploaded', 'accepted', 'rejected'))");
        DB::statement("ALTER TABLE onboarding_documents ADD CONSTRAINT onboarding_documents_file_check CHECK ((status = 'pending') = (path IS NULL) AND (path IS NULL) = (mime IS NULL) AND (path IS NULL) = (uploaded_at IS NULL))");
        DB::statement("ALTER TABLE onboarding_documents ADD CONSTRAINT onboarding_documents_rejection_check CHECK ((status = 'rejected') = (rejection_reason IS NOT NULL) AND (rejection_reason IS NULL OR rejection_reason IN ('illegible', 'expired', 'wrong', 'other')))");

        Schema::create('employment_contracts', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('onboarding_file_id')->unique();
            // Art. 25 fr. I, captured by the person once hired (never while a candidate), and their beneficiaries: encrypted,
            // so text (a ciphertext is no JSON). The other fractions come with the contract itself.
            $table->text('marital_status')->nullable();
            $table->text('nationality')->nullable();
            $table->text('address')->nullable();
            $table->text('beneficiaries')->nullable();
            $table->timestampsTz();

            $table->foreign(['onboarding_file_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('onboarding_files')->cascadeOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('employment_contracts');
        Schema::dropIfExists('onboarding_documents');
        Schema::dropIfExists('onboarding_files');
        Schema::dropIfExists('document_requirements');
    }
};
