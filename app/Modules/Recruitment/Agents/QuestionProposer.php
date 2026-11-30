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
 * Proposes interview questions for the criteria of a vacancy, each with the anchors of its four levels. HR accepts or
 * edits them in the kit: nothing is saved by itself.
 */
#[MaxTokens(2000)]
#[Timeout(60)]
final class QuestionProposer implements Agent, HasStructuredOutput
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
        return (string) file_get_contents(resource_path('ai/recruitment/question-proposer.system.md'));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['questions' => $schema->array()->items($schema->object([
            'criterion' => $schema->integer()->required(),
            'text' => $schema->string()->required(),
            'anchors' => $schema->array()->items($schema->string())->required(),
        ]))->required()];
    }
}
