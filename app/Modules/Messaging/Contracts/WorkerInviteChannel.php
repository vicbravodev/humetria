<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Contracts;

/**
 * Whether a company can send a person their access invitation by WhatsApp, before that person exists: the deployment has the
 * function and the invitation template on, and the company has WhatsApp on with the current words accepted. Who has no email
 * is reached only that way.
 */
interface WorkerInviteChannel
{
    public function byWhatsApp(string $tenantId): bool;
}
