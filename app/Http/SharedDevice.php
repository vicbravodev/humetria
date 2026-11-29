<?php

declare(strict_types=1);

namespace App\Http;

use Illuminate\Http\Request;

/**
 * A device a company leaves for anyone to use (Modo tableta). Its mark lives in a cookie of the whole site, so a sign-in on it
 * never rides on the session the identity provider kept for whoever opened it.
 */
final class SharedDevice
{
    public const string COOKIE = 'shared_device';

    public static function is(Request $request): bool
    {
        return $request->cookie(self::COOKIE) !== null;
    }
}
