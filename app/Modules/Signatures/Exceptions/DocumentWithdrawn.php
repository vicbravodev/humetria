<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Exceptions;

use RuntimeException;

/** The module no longer takes the acknowledgement: the acta's transaction rolls back. */
final class DocumentWithdrawn extends RuntimeException {}
