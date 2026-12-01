<?php

declare(strict_types=1);

use App\Modules\Operations\Contracts\SchedulerHeartbeat;
use App\Modules\Operations\Http\Controllers\HealthCheckController;
use App\Modules\Operations\Http\Middleware\AnswerWhenUnreachable;
use App\Modules\Operations\Support\HealthReport;
use Illuminate\Cache\RateLimiter;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;

mutates(HealthCheckController::class, HealthReport::class, AnswerWhenUnreachable::class);

/** @param  list<object>  $masters */
function horizonMasters(array $masters): void
{
    test()->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andReturn($masters);
    test()->mock(WorkloadRepository::class)->shouldReceive('get')->andReturn([['name' => 'default', 'length' => 2, 'wait' => 3]]);
}

beforeEach(function (): void {
    $this->travelTo('2026-11-25 18:00 UTC');
    horizonMasters([(object) ['status' => 'running']]);
    app(SchedulerHeartbeat::class)->beat();
});

it('lives at /health, for an outside monitor without an account', function (): void {
    expect(route('operations.status', absolute: false))->toBe('/health');

    $this->getJson('/health')
        ->assertOk()
        ->assertExactJson(['status' => 'ok', 'queues' => 'running', 'scheduler' => 'on_time']);
});

it('is never cached on the way, so a stale 200 never hides an outage', function (): void {
    expect($this->get('/health')->headers->get('Cache-Control'))->toContain('no-store');
});

it('answers 503 when Horizon is not processing', function (string $status, array $masters): void {
    horizonMasters($masters);

    $this->getJson('/health')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'failing', 'queues' => $status, 'scheduler' => 'on_time']);
})->with([
    'stopped' => ['inactive', []],
    'paused' => ['paused', [(object) ['status' => 'paused']]],
]);

it('answers 503 when Redis does not answer', function (): void {
    test()->mock(MasterSupervisorRepository::class)->shouldReceive('all')->andThrow(new RuntimeException('Connection refused'));

    $this->getJson('/health')->assertStatus(503)->assertJsonPath('queues', 'unreachable');
});

it('answers 503 when the scheduler stopped beating, after 15 whole minutes', function (): void {
    $this->travel(15)->minutes();
    $this->getJson('/health')->assertOk()->assertJsonPath('scheduler', 'on_time');

    $this->travel(1)->minutes();
    $this->getJson('/health')
        ->assertStatus(503)
        ->assertExactJson(['status' => 'failing', 'queues' => 'running', 'scheduler' => 'late']);
});

it('answers 503 when the scheduler never beat', function (): void {
    cache()->flush();

    $this->getJson('/health')->assertStatus(503)->assertJsonPath('scheduler', 'late');
});

it('says nothing of the queues beyond their state: no names, lengths or jobs', function (): void {
    expect($this->get('/health')->getContent())->not->toContain('default')->not->toContain('length');
});

/** Asks /health as production would with Postgres down: nothing that reads the default connection answers. */
function healthWithoutDatabase(string $cache): Illuminate\Testing\TestResponse
{
    $default = config()->string('database.default');
    config(['database.connections.down' => [...config()->array('database.connections.pgsql'), 'port' => 1], 'database.default' => 'down', 'cache.default' => $cache, 'cache.limiter' => $cache]);
    app()->forgetInstance(RateLimiter::class);

    try {
        return test()->getJson('/health');
    } finally {
        config(['database.default' => $default]);
    }
}

it('answers 503 with its states when Postgres is down, whatever the cache and the sessions live in', function (string $cache, array $scheduler): void {
    config(['session.driver' => 'database']);

    Log::spy();

    $response = healthWithoutDatabase($cache);

    Log::shouldHaveReceived('warning')->with('operations.database_unreachable', ['exception' => QueryException::class])->once();
    $scheduler['scheduler'] === 'unreachable'
        ? Log::shouldHaveReceived('warning')->with('operations.heartbeat_unreachable', ['exception' => QueryException::class])->once()
        : Log::shouldNotHaveReceived('warning', ['operations.heartbeat_unreachable', Mockery::any()]);

    $response->assertStatus(503)
        ->assertExactJson(['status' => 'failing', 'queues' => 'running', ...$scheduler, 'database' => 'unreachable'])
        ->assertHeaderMissing('Set-Cookie');
    expect($response->headers->get('Cache-Control'))->toContain('no-store');
})->with([
    'the cache in Postgres: the throttle and the heartbeat are gone with it' => ['database', ['scheduler' => 'unreachable']],
    'the cache elsewhere' => ['array', ['scheduler' => 'on_time']],
]);

it('says it is failing when something else of the request failed, though every state answers', function (): void {
    test()->mock(RateLimiter::class)->shouldReceive('limiter')->andReturnNull()->shouldReceive('tooManyAttempts')->andThrow(new RuntimeException('The cache table is gone'));

    $this->get('/health')->assertStatus(503)->assertExactJson(['status' => 'failing', 'queues' => 'running', 'scheduler' => 'on_time']);
});

it('opens no session and sends no cookie, however many times it is asked', function (): void {
    config(['session.driver' => 'database']);

    $this->get('/health')->assertOk()->assertHeaderMissing('Set-Cookie');
    $this->get('/health')->assertOk()->assertHeaderMissing('Set-Cookie');

    expect(DB::table('sessions')->count())->toBe(0);
});

it('keeps its throttle per address', function (): void {
    foreach (range(1, 60) as $ignored) {
        $this->getJson('/health')->assertOk();
    }

    $this->getJson('/health')->assertTooManyRequests();
});
