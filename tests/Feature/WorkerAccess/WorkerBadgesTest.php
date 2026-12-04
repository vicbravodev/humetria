<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerBadges;
use App\Modules\WorkerAccess\Data\BadgeSigned;
use App\Modules\WorkerAccess\Events\BadgeLocked;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Support\CompanyWorkerBadges;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;

mutates(CompanyWorkerBadges::class, WorkerBadge::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create();
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->badges = resolve(WorkerBadges::class);
});

/** A badge in use of Ana with her PIN chosen: its code. */
function badgeWithPin(WorkerBadges $badges, string $employeeId, string $pin = '482913'): string
{
    $code = $badges->issue($employeeId)->code;
    $badges->choosePin($code, $pin);

    return $code;
}

it('issues a random code of 12 characters shown once, keeping only its hash, and no PIN until the person chooses one (criterio 5.5)', function (): void {
    Log::spy();

    $issued = $this->badges->issue($this->ana->id);
    $badge = WorkerBadge::query()->sole();

    expect($issued->code)->toMatch('/^[0-9A-HJKMNP-TV-Z]{12}$/')
        ->and($issued->badgeId)->toBe($badge->id)
        ->and($issued->replacedId)->toBeNull()
        ->and($badge->code_hash)->toBe(hash('sha256', $issued->code))->not->toContain($issued->code)
        ->and($badge)->employee_id->toBe($this->ana->id)->pin_hash->toBeNull()->pin_set_at->toBeNull()->revoked_at->toBeNull()
        ->and($this->badges->issue(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id)->code)->not->toBe($issued->code);
    Log::shouldHaveReceived('info')->with('worker_access.badge_issued', ['badge_id' => $badge->id, 'employee_id' => $this->ana->id, 'replaced_id' => null]);
});

it('replaces the badge in use: the one before stops at once (reissued)', function (): void {
    $first = badgeWithPin($this->badges, $this->ana->id);

    $second = $this->badges->issue($this->ana->id);

    expect($second->replacedId)->toBe(WorkerBadge::query()->where('revoked_reason', 'reissued')->sole()->id)
        ->and($this->badges->verify($first, '482913'))->toBeNull()
        ->and(WorkerBadge::query()->whereNull('revoked_at')->sole()->id)->toBe($second->badgeId);
});

it('issues no badge to a person who left or of another company', function (): void {
    $gone = EmployeeFactory::new()->deactivated()->create(['tenant_id' => $this->tenant->id]);
    $other = EmployeeFactory::new()->create(['tenant_id' => Tenant::factory()->create()->id]);

    expect(fn () => $this->badges->issue($gone->id))->toThrow(InvalidArgumentException::class)
        ->and(fn () => $this->badges->issue($other->id))->toThrow(InvalidArgumentException::class)
        ->and(WorkerBadge::query()->count())->toBe(0);
});

it('verifies the badge in use with its PIN and names whose it is', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);

    expect($this->badges->verify($code, '482913'))->toEqual(new BadgeSigned(WorkerBadge::query()->sole()->id, $this->ana->id));
});

it('reads a code typed in lowercase with spaces and dashes, and O, I and L as the digits they look like', function (): void {
    $code = $this->badges->issue($this->ana->id)->code;
    $this->badges->choosePin($code, '482913');
    $typed = strtolower(implode('-', str_split(strtr($code, ['0' => 'O', '1' => 'I']), 4)));

    expect($this->badges->verify(" {$typed} ", '482913')?->employeeId)->toBe($this->ana->id);
});

it('gives the same answer to an unknown badge, a wrong PIN, a revoked badge, one without a PIN yet and a person who left (criterio 5.5)', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);
    $fresh = $this->badges->issue($bea = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id)->code;
    $revoked = badgeWithPin($this->badges, $carla = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id);
    $this->badges->revoke($carla);
    $left = badgeWithPin($this->badges, $dora = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id);
    Employee::query()->whereKey($dora)->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

    expect($this->badges->verify('ZZZZZZZZZZZZ', '482913'))->toBeNull()
        ->and($this->badges->verify($code, '000000'))->toBeNull()
        ->and($this->badges->verify($revoked, '482913'))->toBeNull()
        ->and($this->badges->verify($fresh, '482913'))->toBeNull()
        ->and($this->badges->verify($left, '482913'))->toBeNull()
        ->and($this->badges->verify($code, '482913'))->not->toBeNull();
});

it('locks the badge 15 minutes at the fifth wrong PIN, refusing the right one meanwhile, and says so once', function (): void {
    Event::fake([BadgeLocked::class]);
    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:00:00', 'UTC'));
    $code = badgeWithPin($this->badges, $this->ana->id);

    foreach (range(1, 4) as $try) {
        expect($this->badges->verify($code, '111111'))->toBeNull();
    }
    expect(WorkerBadge::query()->sole())->failed_attempts->toBe(4)->locked_until->toBeNull();

    expect($this->badges->verify($code, '111111'))->toBeNull()
        ->and(WorkerBadge::query()->sole()->locked_until?->toIso8601String())->toBe('2026-12-02T15:15:00+00:00')
        ->and($this->badges->verify($code, '482913'))->toBeNull();
    Event::assertDispatchedTimes(BadgeLocked::class, 1);
    Event::assertDispatched(BadgeLocked::class, fn (BadgeLocked $event): bool => $event->employeeId === $this->ana->id && $event->badgeId === WorkerBadge::query()->sole()->id);

    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:14:59', 'UTC'));
    expect($this->badges->verify($code, '482913'))->toBeNull();

    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:15:00', 'UTC'));
    expect($this->badges->verify($code, '482913'))->not->toBeNull()
        ->and(WorkerBadge::query()->sole())->failed_attempts->toBe(0)->locked_until->toBeNull();
});

it('starts the count again after the right PIN', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);

    foreach (range(1, 4) as $try) {
        $this->badges->verify($code, '111111');
    }
    $this->badges->verify($code, '482913');

    expect(WorkerBadge::query()->sole()->failed_attempts)->toBe(0)
        ->and($this->badges->verify($code, '111111'))->toBeNull()
        ->and(WorkerBadge::query()->sole()->locked_until)->toBeNull();
});

it('lets the person choose their PIN only once, keeping only its hash and when', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:00:00', 'UTC'));
    $code = $this->badges->issue($this->ana->id)->code;
    Log::spy();

    $chosen = $this->badges->choosePin($code, '482913');
    $badge = WorkerBadge::query()->sole();

    expect($chosen)->toEqual(new BadgeSigned($badge->id, $this->ana->id))
        ->and($badge->pin_hash)->not->toBe('482913')->not->toContain('482913')
        ->and($badge->pin_set_at?->toIso8601String())->toBe('2026-12-02T15:00:00+00:00')
        ->and($this->badges->choosePin($code, '111111'))->toBeNull()
        ->and($this->badges->verify($code, '111111'))->toBeNull()
        ->and($this->badges->verify($code, '482913'))->not->toBeNull();
    Log::shouldHaveReceived('info')->with('worker_access.badge_pin_chosen', ['badge_id' => $badge->id, 'employee_id' => $this->ana->id]);
});

it('lets no PIN be chosen for an unknown or revoked badge, nor for a person who left', function (): void {
    $revoked = $this->badges->issue($this->ana->id)->code;
    $this->badges->revoke($this->ana->id);
    $left = $this->badges->issue($bea = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id)->code;
    Employee::query()->whereKey($bea)->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

    expect($this->badges->choosePin('ZZZZZZZZZZZZ', '482913'))->toBeNull()
        ->and($this->badges->choosePin($revoked, '482913'))->toBeNull()
        ->and($this->badges->choosePin($left, '482913'))->toBeNull()
        ->and(WorkerBadge::query()->whereNotNull('pin_hash')->count())->toBe(0);
});

it('clears the PIN, the tries and the lock, so the person chooses another (criterio 5.5)', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);
    foreach (range(1, 5) as $try) {
        $this->badges->verify($code, '111111');
    }

    expect($this->badges->clearPin($this->ana->id))->toBe(WorkerBadge::query()->sole()->id)
        ->and(WorkerBadge::query()->sole())->pin_hash->toBeNull()->pin_set_at->toBeNull()->failed_attempts->toBe(0)->locked_until->toBeNull()
        ->and($this->badges->verify($code, '482913'))->toBeNull()
        ->and($this->badges->choosePin($code, '135790'))->not->toBeNull()
        ->and($this->badges->clearPin(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id))->toBeNull();
});

it('revokes the badge in use (revoked by RH): it stops at once', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);

    expect($this->badges->revoke($this->ana->id))->toBe(WorkerBadge::query()->sole()->id)
        ->and(WorkerBadge::query()->sole()->revoked_reason)->toBe('revoked_by_hr')
        ->and($this->badges->verify($code, '482913'))->toBeNull()
        ->and($this->badges->revoke($this->ana->id))->toBeNull();
});

it('says whether a badge still serves for the next step, and stops serving when revoked, locked or of someone who left', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);
    $id = WorkerBadge::query()->sole()->id;

    expect($this->badges->stillValid($id))->toEqual(new BadgeSigned($id, $this->ana->id));

    WorkerBadge::query()->whereKey($id)->update(['locked_until' => now()->addMinute()]);
    expect($this->badges->stillValid($id))->toBeNull();

    WorkerBadge::query()->whereKey($id)->update(['locked_until' => null]);
    Employee::query()->whereKey($this->ana->id)->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);
    expect($this->badges->stillValid($id))->toBeNull();

    Employee::query()->whereKey($this->ana->id)->update(['deactivated_at' => null, 'terminated_on' => null]);
    $this->badges->revoke($this->ana->id);
    expect($this->badges->stillValid($id))->toBeNull()
        ->and($this->badges->stillValid('00000000-0000-4000-8000-000000000000'))->toBeNull()
        ->and($code)->toBeString();
});

it('tells RH of each person whether they have a badge, since when, whether they chose their PIN and until when it is locked; never its code', function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-02 15:00:00', 'UTC'));
    $code = badgeWithPin($this->badges, $this->ana->id);
    $bea = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    $this->badges->issue($bea->id);
    $none = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id]);
    foreach (range(1, 5) as $try) {
        $this->badges->verify($code, '111111');
    }

    $summaries = $this->badges->summaries([$this->ana->id, $bea->id, $none->id]);

    expect(array_keys($summaries))->toEqualCanonicalizing([$this->ana->id, $bea->id])
        ->and($summaries[$this->ana->id]->pinChosen)->toBeTrue()
        ->and($summaries[$this->ana->id]->issuedAt->toIso8601String())->toBe('2026-12-02T15:00:00+00:00')
        ->and($summaries[$this->ana->id]->lockedUntil?->toIso8601String())->toBe('2026-12-02T15:15:00+00:00')
        ->and($summaries[$bea->id]->pinChosen)->toBeFalse()
        ->and($summaries[$bea->id]->lockedUntil)->toBeNull()
        ->and(json_encode($summaries))->not->toContain($code)
        ->and($this->badges->summaries([]))->toBe([]);
});

it('counts the active people of the company with a badge in use', function (): void {
    $this->badges->issue($this->ana->id);
    $this->badges->issue($this->ana->id);
    $this->badges->issue($bea = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id);
    $this->badges->issue($carla = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id);
    $this->badges->revoke($carla);
    Employee::query()->whereKey($bea)->update(['deactivated_at' => now(), 'terminated_on' => now()->toDateString()]);

    expect($this->badges->count())->toBe(1);
});

it('keeps one badge in use per person in the database itself', function (): void {
    WorkerBadge::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);

    expect(fn () => WorkerBadge::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]))->toThrow(QueryException::class);
});

it('does not read, verify nor change the badges of another company', function (): void {
    $code = badgeWithPin($this->badges, $this->ana->id);
    workIn(Tenant::factory()->create());

    expect(WorkerBadge::query()->count())->toBe(0)
        ->and(WorkerBadge::query()->update(['revoked_at' => now()]))->toBe(0)
        ->and(resolve(WorkerBadges::class)->verify($code, '482913'))->toBeNull()
        ->and(resolve(WorkerBadges::class)->choosePin($code, '111111'))->toBeNull()
        ->and(resolve(WorkerBadges::class)->revoke($this->ana->id))->toBeNull()
        ->and(resolve(WorkerBadges::class)->clearPin($this->ana->id))->toBeNull()
        ->and(resolve(WorkerBadges::class)->count())->toBe(0);

    workIn($this->tenant);
    expect($this->badges->verify($code, '482913'))->not->toBeNull();
});
