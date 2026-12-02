<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/**
 * A status of Meta for a message that is no delivery of a company: Meta's id, the id of ours it carried back, the status as
 * `DeliveryStatus` writes it (sent, delivered, read, failed), when, and the `FailureCause` of a failure. Never the phone.
 */
final readonly class ChatStatus
{
    public function __construct(
        public string $providerMessageId,
        public ?string $callbackId,
        public string $status,
        public int $timestamp,
        public ?string $failureCause,
    ) {}
}
