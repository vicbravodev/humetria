<?php

declare(strict_types=1);

return [

    /*
    |--------------------------------------------------------------------------
    | Trusted Proxies
    |--------------------------------------------------------------------------
    |
    | The load balancers or reverse proxies whose X-Forwarded-* headers are
    | believed (scheme, host, port and client IP). A comma-separated list of
    | IPs or CIDR ranges, or "*" to trust whoever calls. Unset trusts none,
    | so nobody can fake HTTPS or their IP by sending the header themselves.
    | Laravel's own TrustProxies middleware (global stack) reads this key.
    |
    */

    'proxies' => env('TRUSTED_PROXIES') ?: null,

    /*
    |--------------------------------------------------------------------------
    | Cloudflare
    |--------------------------------------------------------------------------
    |
    | The edges of Cloudflare, which stand in front of the site: a request that
    | came from one of them (as its caller, or as the address the trusted proxy
    | reports) is believed about CF-Connecting-IP, the person's own address.
    | From anyone else that header is ignored (App\Http\Middleware\
    | TrustCloudflare). Published at https://www.cloudflare.com/ips (read
    | 2026-11-30); how to check it in production: docs/operations/client-ip.md.
    |
    */

    'cloudflare' => [
        '173.245.48.0/20', '103.21.244.0/22', '103.22.200.0/22', '103.31.4.0/22', '141.101.64.0/18', '108.162.192.0/18',
        '190.93.240.0/20', '188.114.96.0/20', '197.234.240.0/22', '198.41.128.0/17', '162.158.0.0/15', '104.16.0.0/13',
        '104.24.0.0/14', '172.64.0.0/13', '131.0.72.0/22',
        '2400:cb00::/32', '2606:4700::/32', '2803:f800::/32', '2405:b500::/32', '2405:8100::/32', '2a06:98c0::/29', '2c0f:f248::/32',
    ],

];
