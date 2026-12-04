<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * Opens a new QR screen of the current company by its code of six digits, once, as its link does (ActivateKioskDevice): the
 * screen gets a fresh secret that only its cookie keeps, and the code and the link die. What is typed names no screen, so
 * each try is counted, before comparing, against every code of the company still waiting: each takes 5 (config), the sixth
 * refused even when right. Null, changing nothing else, for anything that fails: wrong, expired, used, out of tries, of a
 * screen revoked, of an archived center or of another company. The code never reaches a log.
 */
final readonly class ActivateKioskByCode
{
    public function __construct(private CurrentTenant $tenant, private WorkCenters $workCenters) {}

    public function handle(string $code): ?string
    {
        $now = CarbonImmutable::now();
        self::waiting($now)->increment('code_tries');
        $hash = KioskDevice::hashCode($this->tenant->id(), $code);
        $pending = self::waiting($now)->where('code_hash', $hash)->where('code_tries', '<=', config()->integer('attendance.kiosk_code.attempts'));
        $kiosk = (clone $pending)->first();

        if ($kiosk === null || $this->workCenters->findActive($kiosk->work_center_id) === null) {
            Log::warning('attendance.kiosk_code_refused', []);

            return null;
        }

        $secret = Str::random(48);

        // One conditional UPDATE: of two tablets typing the same code at once, only one finds it still waiting.
        if ($pending->update(['token_hash' => KioskDevice::hashToken($secret), 'activated_at' => $now, 'code_hash' => null, 'code_expires_at' => null]) !== 1) {
            Log::warning('attendance.kiosk_code_refused', []);

            return null;
        }

        Log::info('attendance.kiosk_activated', ['kiosk_id' => $kiosk->id, 'via' => 'code']);

        return $secret;
    }

    /**
     * The company's codes still waiting: not yet ended, of a screen never opened nor revoked.
     *
     * @return Builder<KioskDevice>
     */
    private static function waiting(CarbonImmutable $now): Builder
    {
        return KioskDevice::query()->whereNotNull('code_hash')->where('code_expires_at', '>', $now)->whereNull('activated_at')->whereNull('revoked_at');
    }
}
