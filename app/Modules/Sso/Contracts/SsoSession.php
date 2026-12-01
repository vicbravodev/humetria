<?php

declare(strict_types=1);

namespace App\Modules\Sso\Contracts;

/**
 * Whether the person signed in on this session through a single sign-on provider. The provider keeps its own session on the
 * device, so whoever comes next can sign back in there without typing anything.
 */
interface SsoSession
{
    public function signedIn(int $userId): bool;

    /**
     * The companies a session that a company's provider opened is confined to (each provider vouches only for its own
     * company); null when the session is not confined: opened with a password, by the platform's provider, or by no one.
     *
     * @return list<string>|null
     */
    public function confinedTo(int $userId): ?array;
}
