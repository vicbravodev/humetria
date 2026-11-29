<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Events;

/** The WhatsApp of a notice of the portal failed for good: the module that sent it mails it instead (rule 9 of the WhatsApp design). */
final readonly class PortalNoticeUndelivered
{
    public function __construct(
        public string $tenantId,
        public string $template,
        public string $subjectId,
        public string $employeeId,
    ) {}
}
