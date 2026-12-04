<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Exceptions;

use RuntimeException;

/**
 * A center's own rules that cannot be saved (criterio 4.1): `$field` is what RH sent wrong and `$message` what the panel tells
 * them, in Spanish.
 */
final class CenterRulesRefused extends RuntimeException
{
    public function __construct(public readonly string $field, string $message)
    {
        parent::__construct($message);
    }
}
