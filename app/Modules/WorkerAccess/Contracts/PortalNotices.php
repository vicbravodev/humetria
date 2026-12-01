<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\PortalNotice;

/**
 * The WhatsApp of a notice of the portal, besides its mail: the module always mails the notice itself to whoever has an address
 * (decision 1), and this queues the WhatsApp when the company reaches the person there (its button opens the page by its short
 * address), holding one message of the month's 80 % for notices. If the WhatsApp fails for good the mail already went. In the
 * current company.
 */
interface PortalNotices
{
    /** Queues the WhatsApp of the notice, or logs `worker_access.notice_whatsapp_skipped` with why it does not go. */
    public function send(PortalNotice $notice): void;

    /**
     * Whether the notice would go by WhatsApp to the person, by the same rules as `send` but the month's quota (nothing is held):
     * a person who left or does not exist is not reached.
     */
    public function reachesByWhatsApp(string $employeeId, ?string $mobile, string $template): bool;
}
