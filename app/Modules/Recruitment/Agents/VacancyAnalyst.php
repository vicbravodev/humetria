<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Agents;

use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/**
 * Reads a saved vacancy (its profile, criteria, range and kit) and returns its gaps and the phrases that discriminate or
 * are vague, each with its reason. It has no tools and no memory; the code keeps only the phrases that are really in the
 * vacancy, and HR decides what to change.
 */
#[MaxTokens(1200)]
#[Timeout(60)]
final class VacancyAnalyst implements Agent, HasStructuredOutput
{
    use Promptable;

    public function provider(): string
    {
        return config()->string('humi.provider');
    }

    public function model(): string
    {
        return config()->string('humi.model');
    }

    public function instructions(): string
    {
        return (string) file_get_contents(resource_path('ai/recruitment/vacancy-analyst.system.md'));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['findings' => $schema->array()->items($schema->object([
            'phrase' => $schema->string()->nullable()->required(),
            'message' => $schema->string()->required(),
            'criterion' => $schema->integer()->nullable()->required(),
            'suggestion' => $schema->string()->nullable()->required(),
        ]))->required()];
    }
}
