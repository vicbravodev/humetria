<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Contracts\PairedScreens;
use App\Modules\Attendance\Data\PairedScreen;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Http\Request;

/** The screen of the cookie, read as the tablet's badge steps read it (KioskBadgeController): every other cause is null. */
final readonly class CookiePairedScreens implements PairedScreens
{
    public function __construct(private Companies $companies, private WorkCenters $workCenters) {}

    public function current(Request $request): ?PairedScreen
    {
        $secret = $request->cookie(self::COOKIE);
        $kiosk = is_string($secret) && $this->companies->current()->allows('attendance') ? KioskDevice::findActive($secret) : null;

        if ($kiosk === null || ! $kiosk->may_punch || $this->workCenters->findActive($kiosk->work_center_id) === null) {
            return null;
        }

        return new PairedScreen($kiosk->id, $kiosk->work_center_id);
    }
}
