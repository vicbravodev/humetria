<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Contracts;

use App\Modules\WorkerAccess\Data\SignedBy;
use App\Modules\WorkerAccess\Data\WorkerIdentity;

/**
 * A verified signature of the person's key (to mark, to read their week) opens their session, as entering with the key does; the
 * phone then remembers who they are for 30 days. The center's tablet and the offline delivery never call it.
 */
interface WorkerSignIn
{
    /**
     * Opens the session of whoever signed: a session by key of that same person only renews its recent proof (same id); any other
     * case (none, another person's, one opened with a link) starts one by key, with a new id, and remembers the person.
     */
    public function open(SignedBy $signed): void;

    /** Closes the session and forgets the remembered person («No soy», «Salir»). */
    public function close(): void;

    /**
     * The person this phone remembers (`employeeId`), with no session: only while the key that left it is in use, it was left after
     * the person's `valid_after` and less than 30 days ago, the person is active and the company not blocked. Never a session.
     */
    public function remembered(): ?string;

    /** The person of the session only when it was opened with their key; a session opened with a link is not enough. */
    public function withKey(): ?WorkerIdentity;
}
