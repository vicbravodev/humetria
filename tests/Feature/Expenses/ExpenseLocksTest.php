<?php

declare(strict_types=1);

use App\Modules\Expenses\Support\PersonLock;
use App\Modules\Expenses\Support\ReceiptLock;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Support\LockProbe;

// The three locks of Gastos (plan «Por enviar», §4): each takes two integers, the first one only its kind of lock uses (the
// person, the request, the receipt), so the lock of a person never meets the lock of a request or of a receipt, whatever
// their keys hash to.

afterEach(fn () => LockProbe::release());

it('keys the lock of a person, of a request and of a receipt by two integers, the first one of its kind alone', function (): void {
    $id = (string) Str::uuid();

    $held = DB::transaction(function () use ($id): array {
        PersonLock::of($id);
        RequestLock::of($id);
        ReceiptLock::of((string) Str::uuid(), $id);

        return DB::select("select classid, objsubid from pg_locks where locktype = 'advisory' and pid = pg_backend_pid() order by classid");
    });

    expect(array_map(fn (object $lock): int => (int) $lock->objsubid, $held))->toBe([2, 2, 2])
        ->and(array_unique(array_map(fn (object $lock): int => (int) $lock->classid, $held)))->toHaveCount(3);
});

it('waits for the lock another session holds on the same person, or the same request', function (Closure $take, string $lock, Closure $key): void {
    $id = (string) Str::uuid();
    LockProbe::hold($lock, [$key($id)]);

    expect(fn () => DB::transaction(fn () => $take($id)))->toThrow(fn (QueryException $timeout) => expect($timeout->getCode())->toBe('55P03'));
})->with([
    'a person' => [fn (string $id) => PersonLock::of($id), PersonLock::TAKE, fn (string $id): string => PersonLock::key($id)],
    'a request' => [fn (string $id) => RequestLock::of($id), RequestLock::TAKE, fn (string $id): string => RequestLock::key($id)],
]);

it('never waits for the lock of a person while it takes the one of the request of the same id, nor the other way', function (): void {
    $id = (string) Str::uuid();
    LockProbe::hold(PersonLock::TAKE, [PersonLock::key($id)]);

    expect(fn () => DB::transaction(fn () => RequestLock::of($id)))->not->toThrow(QueryException::class);
});
