<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Actions;

use App\Actions\RecordAudit;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * «Quitar este teléfono»: the person removes the phone of their session. Its key stops signing and its session ends; to enter
 * again they need a new invitation from RH. Removing it again changes nothing.
 */
final readonly class RemoveAppPhone
{
    public function __construct(private RecordAudit $audit) {}

    public function handle(string $keyId): void
    {
        $key = WorkerCredential::query()->findOrFail($keyId);

        $removed = DB::transaction(function () use ($key): bool {
            if (WorkerCredential::query()->whereKey($key->id)->whereNull('revoked_at')->update(['revoked_at' => CarbonImmutable::now(), 'revoked_reason' => 'removed']) !== 1) {
                return false;
            }

            AppSessions::close($key);
            $this->audit->handle('worker_access.app_phone_removed', $key, ['employee_id' => $key->employee_id]);

            return true;
        });

        if ($removed) {
            Log::info('worker_access.app_phone_removed', ['key_id' => $key->id, 'employee_id' => $key->employee_id]);
        }
    }
}
