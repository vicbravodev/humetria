<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/**
 * A status of Meta for a message that is no delivery of a company: Meta's id, the id of ours it carried back, the status as
 * `DeliveryStatus` writes it (sent, delivered, read, failed), when, and the `FailureCause` of a failure. Never the phone.
 */
final readonly class ChatStatus
{
    /** The callback id of a WhatsApp notice to the team is this prefix and its uuid: its statuses are ignored, never kept. */
    public const string TEAM_CALLBACK_PREFIX = 'team:';

    public function __construct(
        public string $providerMessageId,
        public ?string $callbackId,
        public string $status,
        public int $timestamp,
        public ?string $failureCause,
    ) {}
}
