<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/** The bar of the person's portal pages: its addresses, the person's tools and how many things wait in them. */
final readonly class PortalFrameData
{
    /**
     * @param  list<array{key: string, label: string, description: string, href: string, pending: int|null}>  $sections
     */
    public function __construct(
        public PortalLinks $links,
        public array $sections,
        public int $pending,
    ) {}
}
