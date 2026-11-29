<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Agents;

use App\Modules\Recruitment\Enums\CriterionVerdict;
use Illuminate\Contracts\JsonSchema\JsonSchema;
use Laravel\Ai\Attributes\MaxTokens;
use Laravel\Ai\Attributes\Timeout;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Promptable;

/**
 * Reads a cleaned CV (without name, contact, dates of birth nor ages) against each criterion of the vacancy, by its
 * number, and answers per criterion a verdict and a literal quote of the CV. It has no tools and no memory; the code checks
 * each quote is in the text, and the decision stays with whoever interviews: it never moves nor rejects an application.
 */
#[MaxTokens(1500)]
#[Timeout(60)]
final class CandidateAssessor implements Agent, HasStructuredOutput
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
        return (string) file_get_contents(resource_path('ai/recruitment/candidate-assessor.system.md'));
    }

    /**
     * @return array<string, mixed>
     */
    public function schema(JsonSchema $schema): array
    {
        return ['verdicts' => $schema->array()->items($schema->object([
            'criterion' => $schema->integer()->required(),
            'verdict' => $schema->string()->enum(array_column(CriterionVerdict::cases(), 'value'))->required(),
            'quote' => $schema->string()->nullable()->required(),
        ]))->required()];
    }
}
