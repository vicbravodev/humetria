<?php

declare(strict_types=1);

/*
| Sanctum keeps the tokens of the app's sessions (contract docs/api/registro-e-inicio.md); the rules of a session are our
| own middleware (RequireAppSession). No cookie or web guard ever authenticates through it, and it adds no route.
*/
return [
    'routes' => false,
    'stateful' => [],
    'guard' => [],
    'expiration' => null,
    'token_prefix' => (string) env('SANCTUM_TOKEN_PREFIX', ''),
];
