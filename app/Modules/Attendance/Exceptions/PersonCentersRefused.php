<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Exceptions;

use RuntimeException;

/** The centers chosen for a person cannot be enabled (criterio 4.2): `$message` is what the panel tells RH, in Spanish. */
final class PersonCentersRefused extends RuntimeException {}
