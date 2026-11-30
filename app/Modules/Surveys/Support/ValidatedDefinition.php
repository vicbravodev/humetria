<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Support\Definition\DefinitionError;
use App\Modules\Surveys\Support\Definition\SurveyDefinition;
use Illuminate\Validation\ValidationException;

/**
 * A definition checked against a survey's mode, as a version keeps it: what SurveyDefinition::toArray() gives, never what
 * came in. Each error goes to its field under `definition.` (`definition.sections.0.questions.2.type`), where the builder
 * paints it.
 */
final class ValidatedDefinition
{
    /**
     * @param  array<array-key, mixed>  $raw
     * @return array<string, mixed>
     *
     * @throws ValidationException with every error of the definition by its path
     */
    public static function of(array $raw, SurveyMode $mode): array
    {
        try {
            return SurveyDefinition::fromArray($raw, $mode)->toArray();
        } catch (DefinitionError $error) {
            $messages = [];
            foreach ($error->errors() as $path => $message) {
                $messages["definition.{$path}"] = $message;
            }

            throw ValidationException::withMessages($messages);
        }
    }

    /**
     * A draft that has no section yet (a survey just made) stays as it is; any other is checked whole.
     *
     * @param  array<array-key, mixed>  $raw
     * @return array<array-key, mixed>
     *
     * @throws ValidationException
     */
    public static function ofDraft(array $raw, SurveyMode $mode): array
    {
        return ($raw['sections'] ?? null) === [] ? $raw : self::of($raw, $mode);
    }
}
