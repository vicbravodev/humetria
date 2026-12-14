<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/**
 * One tool in the person's start: where it goes (an address with no credential), in plain words, and how many things wait
 * for the person in it. `external` marks a page of the web the app has no screen for, and opens in the browser. `detail`,
 * optional and only the app's, says what waits in it for the app to say it in «Pendientes» (counts, amounts and addresses
 * of the person's own; its shape is the tool's, in the contract of the app); a tool that gives none leaves it out.
 */
final readonly class WorkerSectionLink
{
    /** @param  array<string, mixed>|null  $detail */
    public function __construct(
        public string $key,
        public string $label,
        public string $description,
        public string $href,
        public ?int $pending = null,
        public bool $external = false,
        public ?array $detail = null,
    ) {}
}
