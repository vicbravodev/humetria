<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

/**
 * An ARCO request is fulfilled only when its answer reached the person (R28): the email that left, or a delivery by other
 * means that RH records with a note (someone without an email, or an email that never left). Until then it is owed.
 */
return new class extends Migration
{
    public function up(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->timestampTz('delivered_at')->nullable();
            $table->string('delivery_note', 500)->nullable();
        });
    }

    public function down(): void
    {
        Schema::table('data_requests', function (Blueprint $table) {
            $table->dropColumn(['delivered_at', 'delivery_note']);
        });
    }
};
