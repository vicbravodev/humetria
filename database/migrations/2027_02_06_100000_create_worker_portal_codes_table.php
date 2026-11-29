<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * WorkerAccess: the short address of one page of the portal of one company (`/m/{code}`), for the button of a WhatsApp notice,
 * whose variable goes only at the end. Nothing of any person: the same code for everyone of the company.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::create('worker_portal_codes', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('tenant_id')->constrained()->restrictOnDelete();
            $table->string('route_name');
            $table->string('code', 24)->unique();
            $table->timestampsTz();

            $table->unique(['tenant_id', 'route_name']);
        });
    }

    public function down(): void
    {
        Schema::dropIfExists('worker_portal_codes');
    }
};
