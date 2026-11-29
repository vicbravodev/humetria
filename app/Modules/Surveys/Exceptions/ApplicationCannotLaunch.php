<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Exceptions;

use Illuminate\Validation\ValidationException;

/** An application that cannot launch, with why, on the field that has to change (a 422). */
final class ApplicationCannotLaunch extends ValidationException
{
    public const string NOT_DRAFT = 'Esta aplicación ya se lanzó.';

    public const string NO_PEOPLE = 'La audiencia no tiene personas activas. Elige otros centros o áreas.';

    public const string CLOSES_ON_PAST = 'La fecha de cierre ya pasó. Elige otra.';

    public const string OPENS_ON_PAST = 'La fecha de apertura ya pasó. Elige hoy o un día después.';

    public const string NO_QUESTIONS = 'La encuesta necesita al menos una pregunta, sin errores, antes de lanzarse.';

    /** An anonymous application by roster whose audience is smaller than the minimum per group it would freeze. */
    public static function tooFewPeople(int $people, int $minimum): self
    {
        $who = $people === 1 ? '1 persona activa' : "{$people} personas activas";

        return self::because('audience', "La audiencia tiene {$who} y esta encuesta anónima necesita al menos {$minimum} para lanzarse.");
    }

    public static function because(string $field, string $message): self
    {
        return self::withMessages([$field => $message]);
    }
}
