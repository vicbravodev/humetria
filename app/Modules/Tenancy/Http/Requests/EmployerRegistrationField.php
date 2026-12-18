<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Requests;

/**
 * An employer registration with the IMSS as a form takes it: written as its card prints it (Y54-12345-10-1), in lowercase
 * or with spaces, and kept as a letter and ten digits, the only shape the database accepts.
 */
final class EmployerRegistrationField
{
    public const string FORMAT = 'regex:/^[A-Z][0-9]{10}$/';

    public const string FORMAT_MESSAGE = 'Escribe una letra y diez dígitos, como Y54-12345-10-1.';

    /** The registration without its dashes and spaces, in capitals; whatever is not text, as it came. */
    public static function normalize(mixed $written): mixed
    {
        return is_string($written) ? strtoupper((string) preg_replace('/[\s-]+/', '', $written)) : $written;
    }
}
