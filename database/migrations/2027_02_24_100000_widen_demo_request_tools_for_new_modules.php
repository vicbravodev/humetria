<?php

declare(strict_types=1);

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * Reclutamiento, Ingreso de personal, Gastos y viáticos and Encuestas join the demo form. The check admits the four at
 * once, before the code offers them: a release that goes back keeps storing what a newer one asked for.
 */
return new class extends Migration
{
    private const array TOOLS = [
        'nom_035', 'nom_037', 'ley_silla', 'complaints', 'compensation',
        'attendance', 'leave', 'org_chart', 'engagement',
    ];

    private const array NEW_TOOLS = ['recruitment', 'onboarding', 'expenses', 'surveys'];

    public function up(): void
    {
        $this->constrainTools([...self::TOOLS, ...self::NEW_TOOLS]);
    }

    /**
     * Fails while a request asked for one of the new tools: requests are never deleted to roll back.
     */
    public function down(): void
    {
        $this->constrainTools(self::TOOLS);
    }

    /** @param  list<string>  $tools */
    private function constrainTools(array $tools): void
    {
        $allowed = json_encode($tools, JSON_THROW_ON_ERROR);

        DB::statement(<<<SQL
            ALTER TABLE demo_requests
                DROP CONSTRAINT demo_requests_tools_valid,
                ADD CONSTRAINT demo_requests_tools_valid CHECK (
                    CASE WHEN jsonb_typeof(tools) = 'array'
                        THEN jsonb_array_length(tools) >= 0 AND tools <@ '{$allowed}'::jsonb
                        ELSE false
                    END
                )
        SQL);
    }
};
