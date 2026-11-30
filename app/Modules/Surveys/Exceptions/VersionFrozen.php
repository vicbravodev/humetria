<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Exceptions;

use Illuminate\Validation\ValidationException;

/** A version an application already launched: it no longer changes, a change goes into a new version (a 422). */
final class VersionFrozen extends ValidationException
{
    public const string MESSAGE = 'Esta versión ya se lanzó. Crea una versión nueva.';

    public static function make(): self
    {
        return self::withMessages(['definition' => self::MESSAGE]);
    }
}
