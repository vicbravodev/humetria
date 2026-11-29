<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Assistant\Contracts\AiAccess;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Laravel\Ai\Contracts\Agent;
use Laravel\Ai\Contracts\HasStructuredOutput;
use Laravel\Ai\Responses\StructuredAgentResponse;
use Throwable;

/**
 * Every AI of support goes through here, in this order: Humi on with budget left (AiAccess), the AI on for the company
 * (its recruitment settings), then for the vacancy. Off, nothing is called and HR reads «La IA está apagada». A call
 * counts its numbers with AiAccess::record; a failure of the provider is logged by class only (its message could quote
 * what it was sent) and HR reads that it did not answer.
 */
final readonly class RecruitmentAi
{
    public function __construct(private AiAccess $ai) {}

    public function on(Vacancy $vacancy): bool
    {
        return $this->ai->available() && RecruitmentSetting::query()->first()?->ai_enabled === true && $vacancy->ai_enabled;
    }

    /** @throws ValidationException on `ai` */
    public function ensureOn(Vacancy $vacancy): void
    {
        if (! $this->on($vacancy)) {
            throw self::refusal('La IA está apagada.');
        }
    }

    public function redact(string $text): string
    {
        return $this->ai->redact($text);
    }

    /**
     * What the agent answered, with the model that answered it.
     *
     * @return array{answer: array<mixed>, model: string}
     *
     * @throws ValidationException on `ai` when the provider fails
     */
    public function ask(Agent&HasStructuredOutput $agent, string $name, string $prompt): array
    {
        $started = hrtime(true);

        try {
            $response = $agent->prompt($prompt);
        } catch (Throwable $exception) {
            Log::warning('recruitment.ai_failed', ['agent' => $name, 'exception' => $exception::class]);

            throw self::refusal('La IA no respondió. Intenta de nuevo en unos minutos.');
        }

        $this->ai->record($name, $response->usage->inputTokens, $response->usage->outputTokens, intdiv((int) (hrtime(true) - $started), 1_000_000));

        return [
            'answer' => $response instanceof StructuredAgentResponse ? $response->toArray() : [],
            // The version the provider says answered; the one configured when it says none.
            'model' => $response->meta->model ?? config()->string('humi.model'),
        ];
    }

    public static function refusal(string $message): ValidationException
    {
        return ValidationException::withMessages(['ai' => $message]);
    }

    /** A string of the answer, trimmed; '' for anything else. */
    public static function text(mixed $value): string
    {
        return is_string($value) ? trim($value) : '';
    }

    /**
     * The rows of a list of the answer that are objects.
     *
     * @return list<array<mixed>>
     */
    public static function rows(mixed $list): array
    {
        return is_array($list) ? array_values(array_filter($list, is_array(...))) : [];
    }
}
