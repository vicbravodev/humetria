<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Exceptions;

use RuntimeException;

/**
 * A decision on one's own record of attendance (OwnRecord): another person of RH, or the owner, takes it. MESSAGE is what the
 * panel tells the person who tried.
 */
final class OwnRecordRefused extends RuntimeException
{
    public const string MESSAGE = 'No puedes resolver ni corregir tu propio registro de asistencia: lo hace otra persona de Recursos Humanos o el dueño.';

    public function __construct()
    {
        parent::__construct('A decision on one\'s own record of attendance was refused.');
    }
}
