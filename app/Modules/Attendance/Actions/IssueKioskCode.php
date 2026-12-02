<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Models\KioskDevice;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;

/**
 * The code of six digits that opens a new QR screen, for a tablet without a camera, next to its link: good once, for 10
 * minutes (config/attendance.php). A new code voids the one before. Only its HMAC is kept; the code is returned this once
 * and never reaches a log, the audit trail or the database. Null, changing nothing, for a link already opened, revoked or
 * unknown.
 */
final readonly class IssueKioskCode
{
    public function handle(string $linkToken): ?string
    {
        $kiosk = KioskDevice::query()->where('token_hash', KioskDevice::hashToken($linkToken))->whereNull('activated_at')->whereNull('revoked_at')->first();

        if ($kiosk === null) {
            return null;
        }

        // Two codes waiting never share a hash (a unique index): a collision, one in a million, draws again.
        do {
            $code = sprintf('%06d', random_int(0, 999_999));
            $hash = KioskDevice::hashCode($kiosk->tenant_id, $code);
        } while ($hash === $kiosk->code_hash || KioskDevice::query()->where('code_hash', $hash)->exists());

        $kiosk->update([
            'code_hash' => $hash,
            'code_expires_at' => CarbonImmutable::now()->addMinutes(config()->integer('attendance.kiosk_code.minutes')),
            'code_tries' => 0,
        ]);
        Log::info('attendance.kiosk_code_issued', ['kiosk_id' => $kiosk->id]);

        return $code;
    }
}
