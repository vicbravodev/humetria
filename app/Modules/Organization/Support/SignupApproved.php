<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use Carbon\CarbonImmutable;

/**
 * How approving a request went: the person is an employee either way, and their invitation was `sent`, is RH's to hand
 * over (`hand_over`: the link, its code and when it runs out, shown to RH once) or could not go out (`failed`).
 */
final readonly class SignupApproved
{
    public const string SENT = 'sent';

    public const string HAND_OVER = 'hand_over';

    public const string FAILED = 'failed';

    /** @param  self::SENT|self::HAND_OVER|self::FAILED  $invitation */
    public function __construct(
        public string $employeeId,
        public string $name,
        public string $invitation,
        public ?string $url = null,
        public ?string $code = null,
        public ?CarbonImmutable $expiresAt = null,
    ) {}
}
