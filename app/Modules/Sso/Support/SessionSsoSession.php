<?php

declare(strict_types=1);

namespace App\Modules\Sso\Support;

use App\Modules\Sso\Contracts\SsoSession;
use Illuminate\Contracts\Session\Session;

/** Reads the mark the sign-in left in the session: it counts only for the person it was left for. */
final readonly class SessionSsoSession implements SsoSession
{
    public function __construct(private Session $session) {}

    public function signedIn(int $userId): bool
    {
        return $this->session->get('sso.user_id') === $userId;
    }

    public function confinedTo(int $userId): ?array
    {
        if (! $this->signedIn($userId) || $this->session->get('sso.confined') !== true) {
            return null;
        }

        $tenants = $this->session->get('sso.tenants');

        return is_array($tenants) ? array_values(array_filter($tenants, is_string(...))) : [];
    }
}
