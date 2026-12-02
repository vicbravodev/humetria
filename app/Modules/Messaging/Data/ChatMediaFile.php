<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/**
 * A file of a conversation as it crosses the module: always a local temporary file (`path`). Conversations copies it from its
 * disk before sending it and to its disk after a download, and deletes the temporary one.
 */
final readonly class ChatMediaFile
{
    public function __construct(
        public string $path,
        public string $mime,
        public string $name,
        public int $size,
    ) {}
}
