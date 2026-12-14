<?php

declare(strict_types=1);

use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\RecruitmentPendingWork;
use App\Modules\Tenancy\Actions\CreateCompanyRole;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\PendingInbox;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\ApplicationFactory;
use Database\Factories\Recruitment\CandidateFactory;
use Database\Factories\Recruitment\DataRequestFactory;
use Database\Factories\Recruitment\OfferFactory;
use Database\Factories\Recruitment\RequisitionFactory;
use Database\Factories\Recruitment\VacancyFactory;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;

mutates(RecruitmentPendingWork::class);

beforeEach(function (): void {
    // The 20th in Mexico City until 06:00 UTC of the 21st.
    Carbon::setTestNow('2026-11-21 03:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A person of the company whose role is one of its own, made of `$permissions` only. */
function recruitmentRoleMember(Tenant $tenant, array $permissions): User
{
    $role = app(CreateCompanyRole::class)->handle($tenant, 'Solo '.implode(' ', $permissions), $permissions, null, User::factory()->create());
    $person = User::factory()->create();
    TenantMembership::factory()->for($tenant)->for($person)->role(TenantRole::Viewer)->create();
    DB::table('model_has_roles')->where('tenant_id', $tenant->id)->where('model_id', $person->id)->update(['role_id' => $role->id]);

    return $person;
}

/** An offer of the company waiting for approval, for `$candidate` to `$vacancy`. */
function offerToApprove(Tenant $tenant, string $candidate = 'Lucía Ramos', string $vacancy = 'Soldador', ?string $at = null): Offer
{
    $application = ApplicationFactory::new()->createOne([
        'tenant_id' => $tenant->id,
        'candidate_id' => CandidateFactory::new()->createOne(['tenant_id' => $tenant->id, 'name' => $candidate])->id,
        'vacancy_id' => VacancyFactory::new()->createOne(['tenant_id' => $tenant->id, 'title' => $vacancy])->id,
    ]);

    return OfferFactory::new()->createOne(['tenant_id' => $tenant->id, 'application_id' => $application->id, 'status' => OfferStatus::PendingApproval, 'created_at' => $at ?? now()]);
}

/**
 * @param  list<PendingItem>  $items
 * @return list<string>
 */
function titlesOf(array $items): array
{
    return array_map(fn (PendingItem $item): string => $item->title, $items);
}

it('applies to whoever approves requisitions or offers or answers the requests of personal data, and to no one else', function (): void {
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);

    expect($source->module())->toBe('recruitment')
        ->and($source->appliesTo($this->hr))->toBeTrue()
        ->and($source->appliesTo(recruitmentRoleMember($this->tenant, ['view-recruitment', 'approve-requisitions'])))->toBeTrue()
        ->and($source->appliesTo(recruitmentRoleMember($this->tenant, ['view-recruitment', 'approve-offers'])))->toBeTrue()
        ->and($source->appliesTo(recruitmentRoleMember($this->tenant, ['manage-candidate-privacy'])))->toBeTrue()
        ->and($source->appliesTo($viewer = memberOf($this->tenant, TenantRole::Viewer)))->toBeFalse()
        ->and($source->count($viewer))->toBe(0);
});

it('lists a requisition waiting for approval with its job, its area and the day it came', function (): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'job_title' => 'Soldador', 'area' => 'Producción', 'created_at' => '2026-11-19 02:00:00']);
    workIn($this->tenant);

    expect(resolve(RecruitmentPendingWork::class)->items($this->hr, 10))->toEqual([
        new PendingItem('recruitment', 'Requisición: Soldador', 'Producción', null, '2026-11-18', null, '/admin/acme/recruitment/requisitions?tab=pending', 'Revisar'),
    ]);
});

it('lists an offer waiting for approval with its job, its candidate and the day it was written', function (): void {
    $offer = offerToApprove($this->tenant, at: '2026-11-19 02:00:00');
    workIn($this->tenant);

    expect(resolve(RecruitmentPendingWork::class)->items($this->hr, 10))->toEqual([
        new PendingItem('recruitment', 'Oferta: Soldador', 'Lucía Ramos', null, '2026-11-18', null, "/admin/acme/recruitment/offers?tab=pending&offer={$offer->id}", 'Aprobar'),
    ]);
});

it('lists a request of personal data due within five days with its candidate, the day it came and its deadline', function (): void {
    $candidate = CandidateFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Lucía Ramos']);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'received_at' => '2026-11-19 02:00:00', 'due_on' => '2026-11-25']);
    workIn($this->tenant);

    expect(resolve(RecruitmentPendingWork::class)->items($this->hr, 10))->toEqual([
        new PendingItem('recruitment', 'Solicitud de datos personales', 'Lucía Ramos', null, '2026-11-18', '2026-11-25', '/admin/acme/recruitment/privacy', 'Responder'),
    ]);
});

it('never names a blocked candidate in a request of personal data', function (): void {
    $candidate = CandidateFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Lucía Ramos', 'blocked_at' => now()]);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'due_on' => '2026-11-25']);
    workIn($this->tenant);

    expect(resolve(RecruitmentPendingWork::class)->items($this->hr, 10)[0]->subject)->toBe('Candidato bloqueado');
});

it('leaves out what is decided, what is not due yet and what is another company\'s, and counts what it lists', function (): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    RequisitionFactory::new()->approved()->createOne(['tenant_id' => $this->tenant->id]);
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'status' => RequisitionStatus::Rejected, 'decided_at' => now()]);
    offerToApprove($this->tenant);
    OfferFactory::new()->sent()->createOne(['tenant_id' => $this->tenant->id]);
    // Overdue, and due exactly five days from today, are owed; six days out is not yet; delivered is done.
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-10']);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-25']);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-26']);
    DataRequestFactory::new()->answered()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-22']);
    $other = Tenant::factory()->create();
    RequisitionFactory::new()->createOne(['tenant_id' => $other->id]);
    offerToApprove($other);
    DataRequestFactory::new()->createOne(['tenant_id' => $other->id, 'due_on' => '2026-11-22']);
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);

    expect(titlesOf($source->items($this->hr, 10)))->toBe(['Solicitud de datos personales', 'Solicitud de datos personales', 'Requisición: Operador de producción', 'Oferta: Soldador'])
        ->and($source->count($this->hr))->toBe(4);
});

it('shows each kind only to whoever may resolve it', function (array $permissions, string $title): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    offerToApprove($this->tenant);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-25']);
    $person = recruitmentRoleMember($this->tenant, $permissions);
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);

    expect(titlesOf($source->items($person, 10)))->toBe([$title])->and($source->count($person))->toBe(1);
})->with([
    [['view-recruitment', 'approve-requisitions'], 'Requisición: Operador de producción'],
    [['view-recruitment', 'approve-offers'], 'Oferta: Soldador'],
    [['manage-candidate-privacy'], 'Solicitud de datos personales'],
]);

it('gives nothing to whoever may approve but not see Reclutamiento, where the row would lead', function (string $permission): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    offerToApprove($this->tenant);
    $person = recruitmentRoleMember($this->tenant, [$permission]);
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);

    expect($person->can($permission))->toBeTrue()
        ->and($source->appliesTo($person))->toBeFalse()
        ->and($source->count($person))->toBe(0)
        ->and($source->items($person, 10))->toBe([]);
})->with(['approve-requisitions', 'approve-offers']);

it('lists what falls due first, then the oldest, up to the limit', function (): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'job_title' => 'Tornero', 'created_at' => '2026-11-15 12:00:00']);
    offerToApprove($this->tenant, vacancy: 'Pintor', at: '2026-11-12 12:00:00');
    // The same day, an hour later: the hour decides.
    offerToApprove($this->tenant, vacancy: 'Chofer', at: '2026-11-15 13:00:00');
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-24', 'received_at' => '2026-11-01 12:00:00']);
    $candidate = CandidateFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Antes']);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'due_on' => '2026-11-22', 'received_at' => '2026-11-02 12:00:00']);
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);

    $items = $source->items($this->hr, 10);

    expect(array_map(fn (PendingItem $item): string => $item->dueOn ?? $item->title, $items))->toBe(['2026-11-22', '2026-11-24', 'Oferta: Pintor', 'Requisición: Tornero', 'Oferta: Chofer'])
        ->and(titlesOf($source->items($this->hr, 3)))->toBe(['Solicitud de datos personales', 'Solicitud de datos personales', 'Oferta: Pintor']);
});

it('counts in one query', function (): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    offerToApprove($this->tenant);
    DataRequestFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'due_on' => '2026-11-25']);
    workIn($this->tenant);
    $source = resolve(RecruitmentPendingWork::class);
    // The permissions of the person are read once a request, before.
    $source->appliesTo($this->hr);

    $this->expectsDatabaseQueryCount(1);

    expect($source->count($this->hr))->toBe(3);
});

it('reaches the inbox of Pendientes of a company with Reclutamiento', function (): void {
    RequisitionFactory::new()->createOne(['tenant_id' => $this->tenant->id]);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['recruitment'], CarbonImmutable::now(config()->string('app.display_timezone')));
    // Reloaded: the company in memory still says it has no module rows, which would give it every module.
    workIn($this->tenant->refresh());

    expect(resolve(PendingInbox::class)->counts($this->hr))->toBe(['signups' => 0, 'recruitment' => 1]);
});
