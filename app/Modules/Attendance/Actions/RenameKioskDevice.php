<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Models\KioskDevice;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gives a QR screen of the company another name; the tablet keeps showing the code. With `$mayPunch`, RH turns marking with a
 * badge and a PIN on it on or off (criterio 4.2): its own entry, only when it changes. To the audit trail and the log with ids only.
 */
final readonly class RenameKioskDevice
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ModelNotFoundException when the screen is not the company's */
    public function handle(string $kioskId, string $name, ?bool $mayPunch = null): void
    {
        $kiosk = KioskDevice::query()->findOrFail($kioskId);

        $changes = $mayPunch !== null && $mayPunch !== $kiosk->may_punch;

        DB::transaction(function () use ($kiosk, $name, $mayPunch, $changes): void {
            $kiosk->update(['name' => trim($name), ...($changes ? ['may_punch' => $mayPunch] : [])]);
            $this->audit->handle('attendance.kiosk_renamed', $kiosk, ['work_center_id' => $kiosk->work_center_id]);

            if ($changes) {
                $this->audit->handle('attendance.kiosk_punch_changed', $kiosk, ['work_center_id' => $kiosk->work_center_id, 'may_punch' => $mayPunch]);
            }
        });
        Log::info('attendance.kiosk_renamed', ['kiosk_id' => $kiosk->id]);

        if ($changes) {
            Log::info('attendance.kiosk_punch_changed', ['kiosk_id' => $kiosk->id, 'may_punch' => $mayPunch]);
        }
    }
}
