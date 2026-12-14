<?php

declare(strict_types=1);

namespace App\Modules\Organization\Support;

use Illuminate\Http\Request;

/**
 * What the limits of the signup form are keyed by: a keyed hash of the address, never the address, and of the link's
 * token, never the token. The keys live only in the limiter's cache, which expires them within a day.
 */
final class SignupAddressKey
{
    public static function for(Request $request): string
    {
        return 'signup:'.hash_hmac('sha256', $request->ip() ?? '', config()->string('app.key'));
    }

    public static function link(Request $request): string
    {
        $token = $request->route('token');

        return 'signup-link:'.hash('sha256', is_string($token) ? $token : '');
    }
}
