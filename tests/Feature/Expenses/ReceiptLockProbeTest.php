<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\ReceiptLock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

mutates(ReceiptLock::class);

// The lock of a receipt of a company, held until the transaction ends (plan «Por enviar», §4): another session holds it (the
// probe), and whoever takes it waits; here, until the test's lock_timeout gives up with 55P03.

afterEach(fn () => LockProbe::release());

/** Holds, from the probe's session, the lock of `$receipt` of `$tenantId`. */
function holdReceiptLock(string $tenantId, string $receipt): void
{
    LockProbe::hold(ReceiptLock::TAKE, [ReceiptLock::keysInOrder($tenantId, [$receipt])[0]]);
}

function lockTimedOut(): Closure
{
    return fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03');
}

it('waits for the lock another session holds on the same receipt of the company, whatever its case', function (): void {
    $tenantId = (string) Str::uuid();
    holdReceiptLock($tenantId, '5f8e2a1c-3b4d-4e6f-9a7b-1c2d3e4f5a6b');

    expect(fn () => DB::transaction(fn () => ReceiptLock::of($tenantId, '5F8E2A1C-3B4D-4E6F-9A7B-1C2D3E4F5A6B')))->toThrow(lockTimedOut());
});

it('takes the lock of every receipt it is given', function (): void {
    $tenantId = (string) Str::uuid();
    holdReceiptLock($tenantId, str_repeat('b', 64));

    expect(fn () => DB::transaction(fn () => ReceiptLock::of($tenantId, null, str_repeat('a', 64), str_repeat('b', 64))))->toThrow(lockTimedOut());
});

it('never waits for another receipt, nor for the same one of another company', function (): void {
    $tenantId = (string) Str::uuid();
    holdReceiptLock($tenantId, str_repeat('a', 64));

    expect(fn () => DB::transaction(function () use ($tenantId): void {
        ReceiptLock::of($tenantId, str_repeat('b', 64));
        ReceiptLock::of((string) Str::uuid(), str_repeat('a', 64));
    }))->not->toThrow(QueryException::class);
});
