<?php

declare(strict_types=1);

namespace App\Modules\Conversations\Exceptions;

use RuntimeException;

/** A file the console cannot send, by its type or its size: nothing was kept and nothing went out. Its message is safe to show. */
final class AttachmentRefused extends RuntimeException {}
