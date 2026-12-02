<?php

declare(strict_types=1);

namespace App\Modules\Messaging\Data;

/**
 * What the provider answered to one send: accepted with its message id, or failed with a cause. Meta may also say how it reads
 * the recipient (`contacts[0].wa_id`), which outside Mexico can differ from the number written.
 */
final readonly class SendOutcome
{
    private function __construct(
        public ?string $providerMessageId,
        public ?FailureCause $cause,
        public ?string $recipientWaId = null,
    ) {}

    public static function accepted(string $providerMessageId, ?string $recipientWaId = null): self
    {
        return new self($providerMessageId, null, $recipientWaId);
    }

    public static function failed(FailureCause $cause): self
    {
        return new self(null, $cause);
    }

    public function isAccepted(): bool
    {
        return $this->cause === null;
    }
}
