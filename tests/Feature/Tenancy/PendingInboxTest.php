<?php

declare(strict_types=1);

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PendingInbox;
use Carbon\CarbonImmutable;

mutates(PendingInbox::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->user = User::factory()->create();
});

function inboxOf(PendingWork ...$sources): PendingInbox
{
    return new PendingInbox($sources, resolve(CompanyModules::class), resolve(CurrentTenant::class));
}

/** @return list<string> */
function pendingTitles(iterable $items): array
{
    $titles = [];

    foreach ($items as $item) {
        $titles[] = $item instanceof PendingItem ? $item->title : '';
    }

    return $titles;
}

it('joins the sources the person may resolve, soonest due first, then oldest', function (): void {
    $inbox = inboxOf(
        pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20', '2026-12-03', 'A'), pendingRow('vacations', '2026-11-01', title: 'B')]),
        pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-25', '2026-12-01', 'C')]),
    );

    expect(pendingTitles($inbox->page($this->user, null, 1)->items()))->toBe(['C', 'A', 'B'])
        ->and($inbox->counts($this->user))->toBe(['vacations' => 2, 'expenses' => 1])
        ->and($inbox->applies($this->user))->toBeTrue();
});

it('breaks a tie of the same due day, and of no due day, by the oldest first', function (): void {
    $inbox = inboxOf(pendingWorkSource('vacations', [
        pendingRow('vacations', '2026-11-10', title: 'later, no due'),
        pendingRow('vacations', '2026-11-20', '2026-12-01', 'later, due'),
        pendingRow('vacations', '2026-11-02', title: 'older, no due'),
        pendingRow('vacations', '2026-11-05', '2026-12-01', 'older, due'),
    ]));

    expect(pendingTitles($inbox->page($this->user, null, 1)->items()))->toBe(['older, due', 'later, due', 'older, no due', 'later, no due']);
});

it('leaves out a source whose module the company does not have', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')));
    $expenses = pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-25')]);
    $inbox = inboxOf(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]), $expenses);

    expect($inbox->counts($this->user))->toBe(['vacations' => 1])
        ->and(pendingTitles($inbox->page($this->user, null, 1)->items()))->toHaveCount(1)
        ->and($inbox->page($this->user, null, 1)->items()[0]->tool)->toBe('vacations')
        ->and($expenses->asked)->toBe([]);
});

it('does not apply when only a source of a module the company does not have would', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(inboxOf(pendingWorkSource('expenses', []))->applies($this->user))->toBeFalse();
});

it('counts a source of the company itself whatever modules the company has', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['vacations'], CarbonImmutable::now(config()->string('app.display_timezone')));
    $inbox = inboxOf(pendingWorkSource(PendingWork::COMPANY, [pendingRow('channels', '2026-11-20')]));

    expect($inbox->counts($this->user))->toBe(['channels' => 1])
        ->and($inbox->applies($this->user))->toBeTrue()
        ->and(pendingTitles($inbox->page($this->user, 'channels', 1)->items()))->toHaveCount(1);
});

it('leaves out a source that does not apply to the person', function (): void {
    $other = pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-25')], applies: false);
    $inbox = inboxOf(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]), $other);

    expect($inbox->counts($this->user))->toBe(['vacations' => 1])
        ->and($inbox->page($this->user, null, 1)->total())->toBe(1)
        ->and($other->asked)->toBe([])
        ->and(inboxOf($other)->applies($this->user))->toBeFalse()
        ->and(inboxOf()->applies($this->user))->toBeFalse();
});

it('applies with a source that applies though it has nothing waiting', function (): void {
    $inbox = inboxOf(pendingWorkSource('vacations', []));

    expect($inbox->applies($this->user))->toBeTrue()
        ->and($inbox->counts($this->user))->toBe(['vacations' => 0]);
});

it('counts a source by its tool, not its module', function (): void {
    $inbox = inboxOf(
        pendingWorkSource('nom037', [pendingRow('telework', '2026-11-20')]),
        pendingWorkSource('nom035', [pendingRow('screenings', '2026-11-20'), pendingRow('screenings', '2026-11-21')]),
    );

    expect($inbox->counts($this->user))->toBe(['telework' => 1, 'screenings' => 2])
        ->and($inbox->page($this->user, 'telework', 1)->total())->toBe(1)
        ->and(inboxOf(pendingWorkSource('seating', []))->counts($this->user))->toBe(['seating' => 0])
        ->and(inboxOf(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]), pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-21'), pendingRow('vacations', '2026-11-22')]))->counts($this->user))->toBe(['vacations' => 3]);
});

it('filters by tool', function (): void {
    $vacations = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]);
    $inbox = inboxOf($vacations, pendingWorkSource('expenses', [pendingRow('expenses', '2026-11-25'), pendingRow('expenses', '2026-11-26')]));
    $page = $inbox->page($this->user, 'expenses', 1);

    expect($page->total())->toBe(2)
        ->and(array_map(fn (PendingItem $item): string => $item->tool, $page->items()))->toBe(['expenses', 'expenses'])
        ->and($vacations->asked)->toBe([]);
});

it('paginates 25 per page', function (): void {
    $rows = array_map(fn (int $day): PendingItem => pendingRow('vacations', sprintf('2026-10-%02d', $day)), range(1, 30));
    $inbox = inboxOf(pendingWorkSource('vacations', $rows));

    expect($inbox->page($this->user, null, 1)->items())->toHaveCount(25)
        ->and($inbox->page($this->user, null, 1)->perPage())->toBe(25)
        ->and($inbox->page($this->user, null, 2)->items())->toHaveCount(5)
        ->and($inbox->page($this->user, null, 2)->total())->toBe(30)
        ->and($inbox->page($this->user, null, 2)->currentPage())->toBe(2)
        ->and($inbox->page($this->user, null, 3)->items())->toBe([]);
});

it('asks each source for at most 200 rows', function (): void {
    $source = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]);
    inboxOf($source)->page($this->user, null, 1);

    expect($source->asked)->toBe([200]);
});

it('counts each source once per person, until it is told to forget', function (): void {
    $source = pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]);
    $inbox = inboxOf($source);
    $other = User::factory()->create();

    $inbox->counts($this->user);
    $inbox->counts($this->user);
    expect($source->counted)->toBe(1)
        ->and($inbox->counts($other))->toBe(['vacations' => 1])
        ->and($source->counted)->toBe(2);

    $inbox->forget();
    $inbox->counts($this->user);

    expect($source->counted)->toBe(3);
});

it('reads the sources the modules tag', function (): void {
    tagPendingWork(pendingWorkSource('vacations', [pendingRow('vacations', '2026-11-20')]));

    expect(resolve(PendingInbox::class)->counts($this->user))->toHaveKey('vacations', 1);
});
