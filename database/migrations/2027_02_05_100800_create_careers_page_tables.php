<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * The company's content of its public careers page (Reclutamiento, Task 12a): one page per company with its texts and
 * lists, up to six team photos, and the centers it shows with their public address and photo. The lists keep their limits
 * in the base too.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('careers_pages', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->unique()->constrained()->restrictOnDelete();
            $table->string('headline', 90)->nullable();
            $table->string('pitch', 600)->nullable();
            $table->jsonb('facts')->default('[]');
            $table->jsonb('values')->default('[]');
            $table->jsonb('benefits')->default('[]');
            $table->jsonb('steps')->default('[]');
            $table->jsonb('testimonials')->default('[]');
            $table->string('cover_path')->nullable();
            $table->timestampsTz();
        });

        foreach (['facts' => 3, 'values' => 4, 'benefits' => 12, 'steps' => 6, 'testimonials' => 3] as $column => $max) {
            DB::statement("ALTER TABLE careers_pages ADD CONSTRAINT careers_pages_{$column}_check CHECK (jsonb_typeof({$column}) = 'array' AND jsonb_array_length({$column}) <= {$max})");
        }

        Schema::create('careers_page_photos', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('path');
            $table->string('caption', 120);
            $table->smallInteger('position');
            $table->timestampsTz();

            $table->index(['tenant_id', 'position']);
        });

        Schema::create('careers_locations', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->uuid('work_center_id');
            $table->string('public_address', 300);
            $table->string('how_to_get_there', 600)->nullable();
            $table->string('photo_path')->nullable();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'work_center_id']);
            $table->foreign(['work_center_id', 'tenant_id'])->references(['id', 'tenant_id'])->on('work_centers')->restrictOnDelete();
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('careers_locations');
        Schema::dropIfExists('careers_page_photos');
        Schema::dropIfExists('careers_pages');
    }
};
