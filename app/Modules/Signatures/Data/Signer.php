<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/** Who signs: a person of the roster (by their key or badge) or an account (by its key). Exactly one of the two. */
final readonly class Signer
{
    private function __construct(public ?string $employeeId, public ?int $userId) {}

    public static function person(string $employeeId): self
    {
        return new self($employeeId, null);
    }

    public static function account(int $userId): self
    {
        return new self(null, $userId);
    }
}
