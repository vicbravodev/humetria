<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Http\Request;

/**
 * What the limits of the public careers pages are keyed by: a keyed hash of the address, never the address (the pattern
 * of the complaints channel). The key lives only in the limiter's cache; without the application key nobody can tell whose
 * address it was.
 */
final class AddressKey
{
    public static function for(Request $request): string
    {
        return 'careers:'.hash_hmac('sha256', $request->ip() ?? '', config()->string('app.key'));
    }
}
