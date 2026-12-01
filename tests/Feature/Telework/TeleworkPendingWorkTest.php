<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Modules\Telework\Support\TeleworkPendingWork;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\PendingInbox;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\CommitteeAssignmentFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\WorkerNoticeFactory;

mutates(TeleworkPendingWork::class);

beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Querétaro']);
    $this->offices = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** An accident notice nobody reviewed, of someone who teleworks from `$center` of `$tenant`. */
function unreviewedAccident(Tenant $tenant, WorkCenter $center, string $name, string $submittedAt, array $notice = []): string
{
    $employee = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => $name]);
    $teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $tenant->id, 'employee_id' => $employee->id]);

    return WorkerNoticeFactory::new()->create(['tenant_id' => $tenant->id, 'teleworker_id' => $teleworker->id, 'submitted_at' => $submittedAt, ...$notice])->id;
}

function teleworkPendingWork(): TeleworkPendingWork
{
    return resolve(TeleworkPendingWork::class);
}

it('belongs to NOM-037 and joins the inbox', function (): void {
    expect(teleworkPendingWork()->module())->toBe('nom037')
        ->and(array_map(get_class(...), iterator_to_array(app()->tagged(App\Contracts\PendingWork::TAG), false)))->toContain(TeleworkPendingWork::class);
});

it('applies to whoever reviews the notices, and not to who only manages telework or only looks', function (): void {
    expect(teleworkPendingWork()->appliesTo($this->hr))->toBeTrue()
        ->and(teleworkPendingWork()->appliesTo(memberOf($this->tenant, TenantRole::Committee)))->toBeTrue()
        ->and(teleworkPendingWork()->appliesTo(memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse();

    // The page a row opens asks for review-workplaces: who only manages telework would meet a 403 there.
    $manager = memberHolding($this->tenant, ['view-telework', 'manage-telework']);
    $this->actingAs($manager)->get(route('tenant.telework.notices.index', ['tenant' => 'acme']))->assertForbidden();
    unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00');
    $inbox = resolve(PendingInbox::class);

    expect(teleworkPendingWork()->appliesTo($manager))->toBeFalse()
        ->and($inbox->counts($manager))->not->toHaveKey('telework')
        ->and($inbox->page($manager, 'telework', 1)->items())->toBe([]);
});

it('tells a lone accident by the person, on its own page, and several by the center, on its list', function (): void {
    $lone = unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00');
    unreviewedAccident($this->tenant, $this->offices, 'Ana Ruiz', '2026-02-20 18:00:00');
    unreviewedAccident($this->tenant, $this->offices, 'Luis Peña', '2026-02-21 18:00:00');

    expect(teleworkPendingWork()->items($this->hr, 10))->toEqual([
        new PendingItem('telework', '2 accidentes sin revisar', null, 'Oficinas Monterrey', '2026-02-20', null, "/admin/acme/telework/notices?center={$this->offices->id}", 'Revisar'),
        new PendingItem('telework', 'Accidente sin revisar', 'Hugo Saiz', 'Planta Querétaro', '2026-02-27', null, "/admin/acme/telework/notices/{$lone}", 'Revisar'),
    ])->and(teleworkPendingWork()->count($this->hr))->toBe(2)
        ->and(teleworkPendingWork()->items($this->hr, 1))->toHaveCount(1);
});

it('leaves out what was reviewed and the notices of another kind', function (): void {
    unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00', ['reviewed_at' => now(), 'reviewed_by' => $this->hr->id, 'review_note' => 'Se ajustó la silla.']);
    unreviewedAccident($this->tenant, $this->offices, 'Ana Ruiz', '2026-02-20 18:00:00', ['kind' => App\Modules\Telework\Enums\NoticeKind::ConditionChange]);

    expect(teleworkPendingWork()->items($this->hr, 10))->toBe([])
        ->and(teleworkPendingWork()->count($this->hr))->toBe(0);
});

it('shows the Comisión only the centers it sits on', function (): void {
    $committee = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignmentFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'user_id' => $committee->id]);
    unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00');
    unreviewedAccident($this->tenant, $this->offices, 'Ana Ruiz', '2026-02-20 18:00:00');

    $items = teleworkPendingWork()->items($committee, 10);

    expect(array_map(fn (PendingItem $item): ?string => $item->detail, $items))->toBe(['Planta Querétaro'])
        ->and(json_encode($items))->not->toContain('Ana Ruiz')
        ->and(teleworkPendingWork()->count($committee))->toBe(1)
        ->and(teleworkPendingWork()->count(memberOf($this->tenant, TenantRole::Committee)))->toBe(0);
});

it('never brings the accidents of another company', function (): void {
    $other = Tenant::factory()->create();
    unreviewedAccident($other, WorkCenter::factory()->for($other)->create(), 'Rita Mora', '2026-02-20 18:00:00');

    expect(teleworkPendingWork()->items($this->hr, 10))->toBe([])
        ->and(teleworkPendingWork()->count($this->hr))->toBe(0);
});

it('counts in a single query', function (): void {
    unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00');
    unreviewedAccident($this->tenant, $this->offices, 'Ana Ruiz', '2026-02-20 18:00:00');
    $this->hr->can('review-workplaces');

    $this->expectsDatabaseQueryCount(1);

    expect(teleworkPendingWork()->count($this->hr))->toBe(2);
});

it('reaches the inbox counted as the tool of telework', function (): void {
    unreviewedAccident($this->tenant, $this->plant, 'Hugo Saiz', '2026-02-27 18:00:00');

    expect(resolve(PendingInbox::class)->counts($this->hr))->toMatchArray(['telework' => 1]);
});
