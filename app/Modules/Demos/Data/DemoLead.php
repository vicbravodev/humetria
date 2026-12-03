<?php

declare(strict_types=1);

namespace App\Modules\Demos\Data;

/**
 * A demo request as another module sees it: who asked, for which company and at which WhatsApp (E.164); `tenantId` is the company
 * it became, if any; `ownerUserId` the person of the staff who owns it.
 */
final readonly class DemoLead
{
    public function __construct(
        public string $id,
        public string $company,
        public string $contactName,
        public string $email,
        public ?string $tenantId,
        public string $whatsapp,
        public ?int $ownerUserId,
        public string $statusLabel,
    ) {}
}
