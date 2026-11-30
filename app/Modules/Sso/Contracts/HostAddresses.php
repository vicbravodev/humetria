<?php

declare(strict_types=1);

namespace App\Modules\Sso\Contracts;

/** The addresses a host name points to (DNS), so the platform never asks an identity provider inside its own network. */
interface HostAddresses
{
    /** @return list<string> every IPv4 and IPv6 address of the host; empty when it does not resolve */
    public function of(string $host): array;
}
