<?php

declare(strict_types=1);

namespace Tests\Support;

use Illuminate\Support\Facades\DB;

/**
 * A second session on the test's database that holds an advisory lock, so a test sees an action take it (plan «Por enviar»,
 * §4): under RefreshDatabase no other session sees what the test writes, but advisory locks are seen across sessions. The
 * test's own session gives up on a lock after 200 ms, and the action fails with SQLSTATE 55P03 when it takes that lock. The
 * probe copies the default connection as it stands, so it reaches the database of a parallel worker too. Release it once
 * the test ends (afterEach): the probe's session goes, and its lock with it.
 */
final class LockProbe
{
    private const string CONNECTION = 'pgsql_probe';

    /** @param  list<string|int>  $bindings */
    public static function hold(string $lock, array $bindings): void
    {
        config(['database.connections.'.self::CONNECTION => config('database.connections.'.config()->string('database.default'))]);
        $probe = DB::connection(self::CONNECTION);
        $probe->beginTransaction();
        $probe->select($lock, $bindings);
        DB::statement("set local lock_timeout = '200ms'");
    }

    public static function release(): void
    {
        DB::purge(self::CONNECTION);
    }
}
