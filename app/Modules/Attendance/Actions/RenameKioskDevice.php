<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Models\KioskDevice;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Gives a QR screen of the company another name; the tablet keeps showing the code. To the audit trail and the log with
 * ids only.
 */
final readonly class RenameKioskDevice
{
    public function __construct(private RecordAudit $audit) {}

    /** @throws ModelNotFoundException when the screen is not the company's */
    public function handle(string $kioskId, string $name): void
    {
        $kiosk = KioskDevice::query()->findOrFail($kioskId);

        DB::transaction(function () use ($kiosk, $name): void {
            $kiosk->update(['name' => trim($name)]);
            $this->audit->handle('attendance.kiosk_renamed', $kiosk, ['work_center_id' => $kiosk->work_center_id]);
        });
        Log::info('attendance.kiosk_renamed', ['kiosk_id' => $kiosk->id]);
    }
}
