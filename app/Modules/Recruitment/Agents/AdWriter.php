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
 * Writes a draft of the ad of a vacancy from its profile and criteria. HR accepts, edits or discards it: nothing is
 * saved by itself.
 */
#[MaxTokens(1500)]
#[Timeout(60)]
final class AdWriter implements Agent, HasStructuredOutput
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
        return (string) file_get_contents(resource_path('ai/recruitment/ad-writer.system.md'));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['ad' => $schema->string()->required()];
    }
}
