<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

/**
 * Who answers a request: a manager from their portal, someone of accounting or the owner in its place from the panel, the
 * person who asked, or the routine. Nobody answers what they asked for themself.
 */
final readonly class Decider
{
    private function __construct(public ?string $employeeId, public ?int $userId, public bool $isOwner) {}

    public static function manager(string $employeeId): self
    {
        return new self($employeeId, null, false);
    }

    public static function accountant(int $userId): self
    {
        return new self(null, $userId, false);
    }

    public static function owner(int $userId): self
    {
        return new self(null, $userId, true);
    }

    public static function requester(string $employeeId): self
    {
        return new self($employeeId, null, false);
    }

    public static function system(): self
    {
        return new self(null, null, false);
    }
}
