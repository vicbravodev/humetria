<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * A person's CURP, RFC and NSS, encrypted. Each one belongs to one person of the company: a keyed hash of the value (the
 * encrypted text changes on every write) is what the company's unique index compares.
 */
return new class extends Migration
{
    private const array DOCUMENTS = ['curp', 'rfc', 'nss'];

    public function up(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            foreach (self::DOCUMENTS as $document) {
                $table->text($document)->nullable();
                $table->char("{$document}_hash", 64)->nullable();
            }
        });

        foreach (self::DOCUMENTS as $document) {
            DB::statement("CREATE UNIQUE INDEX employees_tenant_{$document}_hash_unique ON employees (tenant_id, {$document}_hash) WHERE {$document}_hash IS NOT NULL");
        }
    }

    public function down(): void
    {
        Schema::table('employees', function (Blueprint $table): void {
            foreach (self::DOCUMENTS as $document) {
                $table->dropColumn([$document, "{$document}_hash"]);
            }
        });
    }
};
