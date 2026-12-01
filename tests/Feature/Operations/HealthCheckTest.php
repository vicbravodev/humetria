<?php

declare(strict_types=1);

use App\Modules\Operations\Contracts\SchedulerHeartbeat;
use App\Modules\Operations\Http\Controllers\HealthCheckController;
use Laravel\Horizon\Contracts\MasterSupervisorRepository;
use Laravel\Horizon\Contracts\WorkloadRepository;

mutates(HealthCheckController::class);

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
