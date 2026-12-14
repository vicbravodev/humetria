<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Complaints\Contracts\ComplaintsToAcknowledge;
use App\Modules\Complaints\Data\ComplaintToAcknowledge;
use App\Modules\Complaints\Enums\ComplaintStatus;
use App\Modules\Complaints\Enums\ComplaintType;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintAssignment;
use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Complaints\Support\ComplaintsPendingWork;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\PendingInbox;
use Carbon\CarbonImmutable;
use Illuminate\Support\Carbon;

mutates(ComplaintsPendingWork::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    ComplaintChannel::factory()->forTenant($this->tenant->id)->active()->create(['acknowledge_within_days' => 3]);
});

/** A complaint of `$tenant` held by `$person` (or held no longer, `$ended`). */
function complaintHeldBy(Tenant $tenant, User $person, array $attributes = [], bool $ended = false): Complaint
{
    $channel = ComplaintChannel::query()->withoutGlobalScopes()->where('tenant_id', $tenant->id)->first()
        ?? ComplaintChannel::factory()->forTenant($tenant->id)->active()->create();
    $complaint = Complaint::factory()->create(['tenant_id' => $tenant->id, 'channel_id' => $channel->id, ...$attributes]);
    $assignment = ComplaintAssignment::factory()->state(['tenant_id' => $tenant->id, 'complaint_id' => $complaint->id, 'user_id' => $person->id]);
    ($ended ? $assignment->ended() : $assignment)->create();

    return $complaint;
}

it('applies only to whoever handles complaints', function (): void {
    workIn($this->tenant);
    $source = resolve(ComplaintsPendingWork::class);

    expect($source->module())->toBe('complaints')
        ->and($source->appliesTo($this->hr))->toBeTrue()
        ->and($source->appliesTo(memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse();
});

it('lists a complaint held by the person with its kind, its reference and its deadline, never what it says or who sent it', function (): void {
    $complaint = complaintHeldBy($this->tenant, $this->hr, ['type' => ComplaintType::WorkplaceViolence, 'reference' => 'Q7K2M9PX', 'received_on' => '2026-11-18', 'identity_mode' => 'confidential', 'reporter_name' => 'Rosa Aguilar']);
    workIn($this->tenant);

    $items = resolve(ComplaintsPendingWork::class)->items($this->hr, 10);

    expect($items)->toEqual([
        new PendingItem('complaints', 'Una denuncia espera acuse de recibo', 'Folio Q7K2M9PX', 'Sin datos de quien denuncia', '2026-11-18', '2026-11-21', "/admin/acme/complaints/cases/{$complaint->id}", 'Acusar recibo'),
    ])->and(json_encode($items))->not->toContain('compañera')->not->toContain('Rosa');
});

it('leaves out what is acknowledged, someone else\'s or another company\'s, and counts what it lists', function (): void {
    complaintHeldBy($this->tenant, $this->hr);
    complaintHeldBy($this->tenant, $this->hr, ['status' => ComplaintStatus::InReview, 'acknowledged_at' => now()]);
    complaintHeldBy($this->tenant, memberOf($this->tenant, TenantRole::Owner));
    // The same person handles complaints in another company too.
    $other = Tenant::factory()->create();
    TenantMembership::factory()->for($other)->for($this->hr)->role(TenantRole::Hr)->create();
    complaintHeldBy($other, $this->hr);
    workIn($this->tenant);
    $source = resolve(ComplaintsPendingWork::class);

    expect($source->items($this->hr, 10))->toHaveCount(1)->and($source->count($this->hr))->toBe(1);
});

it('drops a complaint once it is assigned to someone else', function (): void {
    complaintHeldBy($this->tenant, $this->hr, ended: true);
    workIn($this->tenant);
    $source = resolve(ComplaintsPendingWork::class);

    expect($source->items($this->hr, 10))->toBe([])->and($source->count($this->hr))->toBe(0);
});

it('lists the soonest to fall due first, up to the limit', function (): void {
    complaintHeldBy($this->tenant, $this->hr, ['reference' => 'LATER000', 'received_on' => '2026-11-19']);
    complaintHeldBy($this->tenant, $this->hr, ['reference' => 'SOONER00', 'received_on' => '2026-11-17']);
    workIn($this->tenant);

    expect(array_map(fn (PendingItem $item): ?string => $item->subject, resolve(ComplaintsPendingWork::class)->items($this->hr, 1)))->toBe(['Folio SOONER00']);
});

it('counts in one query', function (): void {
    complaintHeldBy($this->tenant, $this->hr);
    workIn($this->tenant);
    $source = resolve(ComplaintsPendingWork::class);

    $this->expectsDatabaseQueryCount(1);

    expect($source->count($this->hr))->toBe(1);
});

it('reaches the inbox of Pendientes of a company with the complaints channel', function (): void {
    complaintHeldBy($this->tenant, $this->hr);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['complaints'], CarbonImmutable::now(config()->string('app.display_timezone')));
    // Reloaded: the company in memory still says it has no module rows, which would give it every module.
    workIn($this->tenant->refresh());

    expect(resolve(PendingInbox::class)->counts($this->hr))->toBe(['signups' => 0, 'complaints' => 1]);
});

it('skips a complaint purged between the count and its rows, and still lists the rest', function (): void {
    $kept = complaintHeldBy($this->tenant, $this->hr, ['reference' => 'KEPT0001', 'received_on' => '2026-11-18']);
    workIn($this->tenant);
    app()->instance(ComplaintsToAcknowledge::class, new class($kept->id) implements ComplaintsToAcknowledge
    {
        public function __construct(private string $kept) {}

        public function count(int $userId): int
        {
            return 2;
        }

        public function soonest(int $userId, int $limit): array
        {
            return [
                new ComplaintToAcknowledge('00000000-0000-4000-8000-000000000000', 'Una denuncia espera acuse de recibo', '2026-11-20'),
                new ComplaintToAcknowledge($this->kept, 'Una denuncia espera acuse de recibo', '2026-11-21'),
            ];
        }
    });

    $items = resolve(ComplaintsPendingWork::class)->items($this->hr, 10);

    expect(array_map(fn (PendingItem $item): string => $item->subject, $items))->toBe(['Folio KEPT0001']);
});
