<?php

declare(strict_types=1);

use App\Modules\WorkerAccess\Models\WorkerDeviceKey;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

const DEVICE_KEY_REASON_MIGRATION = 'migrations/2027_02_18_140000_allow_revoked_by_hr_on_worker_device_keys.php';

it('rolls back with a key RH revoked, which stays revoked since the same moment, and migrates again', function (): void {
    $revoked = WorkerDeviceKey::factory()->create(['revoked_at' => '2026-11-20 15:00:00', 'revoked_reason' => 'revoked_by_hr']);
    $replaced = WorkerDeviceKey::factory()->create(['revoked_at' => '2026-11-21 15:00:00', 'revoked_reason' => 'replaced']);
    $inUse = WorkerDeviceKey::factory()->create();
    $migration = require database_path(DEVICE_KEY_REASON_MIGRATION);
    $row = fn (WorkerDeviceKey $key): array => (array) DB::table('worker_device_keys')->where('id', $key->id)->first(['revoked_at', 'revoked_reason']);
    $before = [$row($revoked), $row($replaced), $row($inUse)];

    $migration->down();

    expect($row($revoked))->toBe(['revoked_at' => $before[0]['revoked_at'], 'revoked_reason' => 'reissued'])
        ->and($row($replaced))->toBe($before[1])
        ->and($row($inUse))->toBe($before[2])
        ->and(fn () => DB::transaction(fn () => DB::table('worker_device_keys')->where('id', $revoked->id)->update(['revoked_reason' => 'revoked_by_hr'])))->toThrow(QueryException::class);

    $migration->up();

    DB::table('worker_device_keys')->where('id', $revoked->id)->update(['revoked_reason' => 'revoked_by_hr']);
    expect($row($revoked)['revoked_reason'])->toBe('revoked_by_hr');
});
