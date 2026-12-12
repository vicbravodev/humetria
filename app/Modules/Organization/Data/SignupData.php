<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

use App\Modules\Organization\Enums\Gender;

/** What a person sent from a signup link, as the form request leaves it: trimmed, the email lowercase and the mobile E.164. */
final readonly class SignupData
{
    public function __construct(public string $name, public Gender $gender, public ?string $email, public ?string $mobile, public ?string $jobTitle) {}
}
