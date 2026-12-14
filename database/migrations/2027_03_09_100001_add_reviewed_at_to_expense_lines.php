<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * Gastos: when accounting reviewed a receipt (accepted it, up to its cap or not, or rejected it), so it knows until when it
 * may undo it (C-29); cleared when the person gives it a new receipt. Receipts reviewed before it have none, and can be
 * undone only while the company sets no limit. No check ties it to the status: the code running before it writes neither.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('expense_lines', function (Blueprint $table) {
            $table->timestampTz('reviewed_at')->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('expense_lines', function (Blueprint $table) {
            $table->dropColumn('reviewed_at');
        });
    }
};
