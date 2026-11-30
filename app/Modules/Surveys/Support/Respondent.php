<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Modules\Surveys\Models\Invitation;
use Illuminate\Validation\ValidationException;

/**
 * Who sends an answer: a person of the roster by their invitation, or someone with the open link, with no name or with the
 * one they wrote (trimmed, from 1 to 120 characters). Whether the name is kept is the survey's mode to say, never this.
 */
final readonly class Respondent
{
    public const int NAME_MAX = 120; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private function __construct(public ?Invitation $invitation, public ?string $name) {}

    public static function roster(Invitation $invitation): self
    {
        return new self($invitation, null);
    }

    public static function openAnonymous(): self
    {
        return new self(null, null);
    }

    /**
     * @throws ValidationException on `respondent_name` when it is blank or longer than 120 characters
     */
    public static function openIdentified(string $name): self
    {
        $name = trim($name);
        if ($name === '') {
            throw self::nameMissing();
        }
        if (mb_strlen($name) > self::NAME_MAX) {
            throw ValidationException::withMessages(['respondent_name' => 'Use como máximo '.self::NAME_MAX.' caracteres.']);
        }

        return new self(null, $name);
    }

    public static function nameMissing(): ValidationException
    {
        return ValidationException::withMessages(['respondent_name' => 'Escriba su nombre.']);
    }
}
