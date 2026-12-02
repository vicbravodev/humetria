<?php

declare(strict_types=1);

namespace App\Contracts;

use App\Data\PendingItem;
use App\Models\User;

/**
 * What waits for a person of the panel in one tool (a request to answer, a case to acknowledge), for the inbox of
 * Pendientes. Each module implements its own and tags it with TAG in its provider: the module decides who sees what, the
 * inbox only joins, orders and pages.
 */
interface PendingWork
{
    public const string TAG = 'pending.work';

    /** A source of the company itself, not of a module: it counts whatever tools the company has (WhatsApp's words to accept). */
    public const string COMPANY = 'company';

    /** The company module this source belongs to (CompanyModules key: 'vacations', 'expenses', 'attendance', 'onboarding', 'recruitment', 'complaints', 'nom037', 'nom035'), or COMPANY. */
    public function module(): string;

    /** Whether this person may resolve anything of this kind at all (permissions only, no query). */
    public function appliesTo(User $user): bool;

    public function count(User $user): int;

    /**
     * Soonest due first, then oldest; at most $limit.
     *
     * @return list<PendingItem>
     */
    public function items(User $user, int $limit): array;
}
