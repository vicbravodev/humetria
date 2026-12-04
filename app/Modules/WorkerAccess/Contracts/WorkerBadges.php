<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\BadgeSigned;
use App\Modules\WorkerAccess\Data\BadgeSummary;
use App\Modules\WorkerAccess\Data\IssuedBadge;
use InvalidArgumentException;

/**
 * The badge and PIN a person without a phone marks with at the center's tablet (criterio 5.5), in the current company. Every way
 * a badge fails (unknown, a wrong PIN, locked, revoked, without a PIN yet, of a person who left) gets the same null.
 */
interface WorkerBadges
{
    /**
     * A new badge for an active person of the company; the one they had in use stops at once (`reissued`).
     *
     * @throws InvalidArgumentException for a person who is not active in the company
     */
    public function issue(string $employeeId): IssuedBadge;

    /** Revokes the person's badge in use (`revoked_by_hr`): its id, null when they had none. */
    public function revoke(string $employeeId): ?string;

    /** Clears the PIN of the person's badge in use, its tries and its lock: they choose another. Its id, null when they had none. */
    public function clearPin(string $employeeId): ?string;

    /** The badge in use with this PIN, of an active person; five wrong PINs in a row lock it 15 minutes. */
    public function verify(string $code, string $pin): ?BadgeSigned;

    /** The person chooses the PIN of their badge in use, only while it has none (the first time, or after RH cleared it). */
    public function choosePin(string $code, string $pin): ?BadgeSigned;

    /** The badge, while it is still in use, not locked and of an active person: each step after the PIN asks again. */
    public function stillValid(string $badgeId): ?BadgeSigned;

    /**
     * @param  list<string>  $employeeIds
     * @return array<string, BadgeSummary> by employee id, only of those with a badge in use
     */
    public function summaries(array $employeeIds): array;

    /** How many active people of the company have a badge in use. */
    public function count(): int;
}
