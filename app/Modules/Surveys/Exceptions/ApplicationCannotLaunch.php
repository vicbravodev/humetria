<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Exceptions;

use Illuminate\Validation\ValidationException;

/** An application that cannot launch, with why, on the field that has to change (a 422). */
final class ApplicationCannotLaunch extends ValidationException
{
    public const string NOT_DRAFT = 'Esta aplicación ya se lanzó.';

    public const string ROSTER_SOON = 'Disponible pronto: por ahora lánzala con enlace abierto.';

    public const string CLOSES_ON_PAST = 'La fecha de cierre ya pasó. Elige otra.';

    public const string OPENS_ON_PAST = 'La fecha de apertura ya pasó. Elige hoy o un día después.';

    public const string NO_QUESTIONS = 'La encuesta necesita al menos una pregunta, sin errores, antes de lanzarse.';

    public static function because(string $field, string $message): self
    {
        return self::withMessages([$field => $message]);
    }
}
