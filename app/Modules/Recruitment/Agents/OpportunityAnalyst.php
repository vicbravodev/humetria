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
 * Reads the counts of a closed process (how many reached and left each stage, how many scores each criterion got) and
 * says where it got stuck and which criterion nobody evaluated. It never sees a person, a note nor an answer.
 */
#[MaxTokens(800)]
#[Timeout(60)]
final class OpportunityAnalyst implements Agent, HasStructuredOutput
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
        return (string) file_get_contents(resource_path('ai/recruitment/opportunity-analyst.system.md'));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['findings' => $schema->array()->items($schema->string())->required()];
    }
}
