<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\PortalNotice;

/**
 * Sends a notice of the portal through the channel the company reaches the person by. When that is WhatsApp it queues the message
 * (its button opens the page by its short address) and holds it from the month's WhatsApp; when it is mail, or WhatsApp cannot go,
 * the module writes the mail itself, to the address this returns. If the WhatsApp fails for good, PortalNoticeUndelivered asks the
 * module for the mail. In the current company.
 */
interface PortalNotices
{
    /** The address the module mails the notice to (in the demo, as well as the WhatsApp); null when nobody is to be mailed. */
    public function send(PortalNotice $notice): ?string;
}
