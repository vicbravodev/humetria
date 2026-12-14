<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Models\SignupLink;

/**
 * A signup link found by its token, inside its company: what its form shows (the company, the center, the area) and
 * whether it takes requests now. A link whose center was archived takes none, like a closed one.
 */
final readonly class OpenedSignupLink
{
    public function __construct(public SignupLink $link, public string $company, public ?string $center, public ?string $area, public string $legalName = '', public string $address = '') {}

    /** open takes requests; paused will again; closed (or expired, or of an archived center) will not until RH acts. */
    public function state(): string
    {
        return match (true) {
            $this->center === null, $this->link->status === SignupLinkStatus::Closed, $this->link->expired() => 'closed',
            $this->link->status === SignupLinkStatus::Paused => 'paused',
            default => 'open',
        };
    }
}
