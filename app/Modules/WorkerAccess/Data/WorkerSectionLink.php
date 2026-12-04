<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/**
 * One tool in the person's start: where it goes (an address with no credential), in plain words, and how many things wait
 * for the person in it. `external` marks a page of the web the app has no screen for, and opens in the browser.
 */
final readonly class WorkerSectionLink
{
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $href,
        public ?int $pending = null,
        public bool $external = false,
    ) {}
}
