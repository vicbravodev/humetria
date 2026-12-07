<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Contracts;

use App\Modules\Attendance\Data\PairedScreen;
use Illuminate\Http\Request;

/**
 * The screen of a center this tablet is paired with, as other modules read it (Firmas signs documents on it): its secret travels
 * in an httpOnly cookie under `a/{slug}`, inside the company already entered.
 */
interface PairedScreens
{
    /** The cookie that holds the screen's secret. */
    public const string COOKIE = 'attendance_kiosk';

    /**
     * The screen of the request's cookie; null without it, for a screen revoked or never opened, one RH did not allow to take
     * marks with a badge, of a center not in use, or of a company without the registro de jornada.
     */
    public function current(Request $request): ?PairedScreen;
}
