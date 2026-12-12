<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

use Carbon\CarbonImmutable;

/**
 * How inviting a person went: `sent` by email, WhatsApp or both (RH never sees the link), `without_email` (nothing reaches them: the
 * link, shown to RH once, to deliver by hand), `unavailable` (the person left or is not the company's; nothing was issued) or
 * `unreachable` (nothing reaches them and nobody would hand it over; nothing was issued) or `has_key` (nothing reaches them and
 * they have a key in use: RH reissues instead; nothing was issued).
 */
final readonly class InvitationOutcome
{
    public const string SENT = 'sent';

    public const string WITHOUT_EMAIL = 'without_email';

    public const string UNAVAILABLE = 'unavailable';

    /** Nothing reaches the person and no RH is there to hand the link over (a queued batch): no link was made. */
    public const string UNREACHABLE = 'unreachable';

    /** Nothing reaches the person and they have a key in use: RH is not handed a link to add a key of its own (a reissue is). */
    public const string HAS_KEY = 'has_key';

    /** @param  self::SENT|self::WITHOUT_EMAIL|self::UNAVAILABLE|self::UNREACHABLE|self::HAS_KEY  $status */
    public function __construct(
        public string $status,
        public ?string $url = null,
        /** The short code of the same link («K7Q4-MP2X»), handed with it, for the app. */
        public ?string $code = null,
        /** When that link stops opening, for RH to say it to the person it hands it to. */
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
