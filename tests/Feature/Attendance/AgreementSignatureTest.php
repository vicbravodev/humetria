<?php

declare(strict_types=1);

use App\Modules\Attendance\Actions\AcceptAgreement;
use App\Modules\Attendance\Http\Controllers\AgreementController;
use App\Modules\Attendance\Http\Requests\AcceptAgreementRequest;
use App\Modules\Attendance\Models\AgreementAcceptance;
use App\Modules\Attendance\Models\AttendanceAgreement;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Support\AgreementSignableSource;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\CurrentAgreement;
use App\Modules\Attendance\Support\PersonPages;
use App\Modules\Attendance\Support\PunchMemory;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Inertia\Testing\AssertableInertia;
use Tests\Support\PortalSigning;

mutates(AgreementSignableSource::class, AcceptAgreement::class, AgreementController::class, AcceptAgreementRequest::class, PunchMemory::class, AgreementStatus::class, PersonPages::class);

/*
 * The agreement on the electronic record is signed apart, before the first mark (criterio 5.1; spec «Firma por documento» §7):
 * once per version, with a stroke and the key or with the badge and PIN at the center's tablet, never without a signature.
 */
beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
});

function agreementSource(): AgreementSignableSource
{
    return resolve(AgreementSignableSource::class);
}

function currentVersion(): string
{
    return (string) resolve(CurrentAgreement::class)->get()->version;
}

it('hands out the current version whole, with a stroke, on the tablet too, and never without a signature', function (): void {
    $agreement = resolve(CurrentAgreement::class)->get();
    $document = agreementSource()->find('attendance.agreement', currentVersion(), Signer::person($this->ana->id));

    expect(agreementSource()->kinds())->toBe(['attendance.agreement'])
        ->and($document)->not->toBeNull()
        ->kind->toBe('attendance.agreement')->reference->toBe('1')
        ->title->toBe('Acuerdo de registro de jornada, versión 1')
        ->text->toBe($agreement->body."\n\nFirmo que leí este acuerdo y que lo acepto.")
        ->fileSha256->toBeNull()->withStroke->toBeTrue()->onTablet->toBeTrue()->unsignedUrl->toBeNull()
        ->returnUrl->toBe(route('attendance.device.punch.show', 'acme'))
        ->answer->toBe([]);
});

it('finds only the current version, for an active person the roster places, not yet accepted, in a company with Asistencia', function (string $case): void {
    $reference = currentVersion();
    $signer = Signer::person($this->ana->id);
    $answer = [];

    match ($case) {
        'another kind' => null,
        'an older version' => AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]),
        'a version written otherwise' => $reference = '01',
        'an answer' => $answer = ['answer' => 'confirm'],
        'an account' => $signer = Signer::account(1),
        'already accepted' => agreementAccepted($this->ana->id),
        'a person who left' => $this->ana->update(['deactivated_at' => now()]),
        'a person of another company' => $signer = Signer::person(Employee::factory()->create()->id),
        'a company without Asistencia' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
    };

    expect(agreementSource()->find($case === 'another kind' ? 'attendance.week' : 'attendance.agreement', $reference, $signer, $answer))->toBeNull();
})->with(['another kind', 'an older version', 'a version written otherwise', 'an answer', 'an account', 'already accepted', 'a person who left', 'a person of another company', 'a company without Asistencia']);

it('waits for the current version of the person while they have not accepted it', function (): void {
    $waiting = agreementSource()->pendingFor(Signer::person($this->ana->id));

    expect($waiting)->toHaveCount(1)->and($waiting[0]->reference)->toBe('1')
        ->and(agreementSource()->pendingFor(Signer::account(1)))->toBe([]);
    agreementAccepted($this->ana->id);
    expect(agreementSource()->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('the tablet signs the agreement with the badge and PIN, and the acceptance still reads as signed at the tablet', function (): void {
    $result = PortalSigning::atTablet($this->ana, agreementSource());

    $acceptance = AgreementAcceptance::query()->sole();
    expect($result->status)->toBe('signed')
        ->and($acceptance)->signature_id->toBe($result->signatureId)->badge_id->toBeNull()->credential_id->toBeNull()
        ->and(resolve(AgreementStatus::class)->accepted($this->ana->id))->toBeTrue()
        ->and(resolve(AgreementStatus::class)->acceptedWithBadge([$this->ana->id]))->toBe([$this->ana->id => true])
        ->and(agreementSource()->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('keeps nothing when the agreement changed after it was found: accepted in between, a new version, or the person left', function (string $case): void {
    $document = agreementSource()->find('attendance.agreement', currentVersion(), Signer::person($this->ana->id));
    expect($document)->not->toBeNull();

    match ($case) {
        'accepted in between' => agreementAccepted($this->ana->id),
        'a new version' => AttendancePolicy::factory()->create(['tenant_id' => $this->tenant->id, 'retention_months' => 36]),
        'the person left' => $this->ana->update(['deactivated_at' => now()]),
    };
    $before = AgreementAcceptance::query()->count();

    expect(agreementSource()->signed($document, Signer::person($this->ana->id), fake()->uuid()))->toBeFalse()
        ->and(AgreementAcceptance::query()->count())->toBe($before)
        ->and(agreementSource()->signed($document, Signer::account(1), fake()->uuid()))->toBeFalse();
})->with(['accepted in between', 'a new version', 'the person left']);

it('counts the active people of the centers in use still to sign the current version, none without Asistencia', function (): void {
    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'deactivated_at' => now()]);
    agreementAccepted($bob->id);

    expect(agreementSource()->pendingCount())->toBe(1);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    expect(agreementSource()->pendingCount())->toBe(0);
});

it('prints the acta for its signer, for whoever reads the registro of any center, and to nobody else', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    $begun = $this->postJson(route('attendance.device.agreement.options', $slug), ['stroke' => PortalSigning::STROKE, 'version' => 1])->assertOk()->json();
    $this->postJson(route('attendance.device.agreement.accept', $slug), ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])->assertOk();
    $acta = Signature::query()->sole();
    $hr = memberOf($this->tenant, TenantRole::Hr);
    $viewer = memberOf($this->tenant, TenantRole::Viewer);

    $this->get(route('signatures.portal.print', ['tenant' => 'acme', 'acta' => $acta->id]))->assertOk();
    // RH and a viewer read the registro of every center: Ana's center is not theirs to choose.
    $this->actingAs($hr)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk()->assertSee('Acuerdo de registro de jornada, versión 1');
    $this->actingAs($viewer)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertStatus(403);

    expect(agreementSource()->ability())->toBe('view-attendance')
        ->and(agreementSource()->mayPrint('attendance.agreement', '1', $hr->id))->toBeTrue()
        ->and(agreementSource()->mayPrint('attendance.agreement', '2', $hr->id))->toBeFalse()
        ->and(agreementSource()->mayPrint('attendance.agreement', '01', $hr->id))->toBeFalse()
        ->and(agreementSource()->mayPrint('attendance.week', '1', $hr->id))->toBeFalse();

    $other = Tenant::factory()->create(['slug' => 'otra']);
    workIn($other);
    expect(agreementSource()->mayPrint('attendance.agreement', '1', $hr->id))->toBeFalse();
});

it('opens no agreement of another company to sign', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    $carla = EmployeeFactory::new()->create(['tenant_id' => $other->id]);
    PortalSigning::phone($carla);
    workIn($this->tenant);
    asPerson($carla->id);

    $this->postJson(route('attendance.device.agreement.options', 'acme'), ['stroke' => PortalSigning::STROKE, 'version' => 1])->assertNotFound();
    expect(Signature::query()->withoutGlobalScopes()->count())->toBe(0);
});

it('gives RH the level and folio of the acta of the acceptance, with its link, and the old acceptances as they were', function (): void {
    $hr = memberOf($this->tenant, TenantRole::Hr);
    $result = PortalSigning::atTablet($this->ana, agreementSource());
    $acta = Signature::query()->sole();

    $this->actingAs($hr)->get(route('tenant.attendance.people.show', ['acme', $this->ana->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page
            ->where('agreementVersion', 1)
            ->where('agreementWithBadge', true)
            ->where('agreementActa', ['label' => 'Firmado en la tableta · folio '.SignatureFolio::of($acta), 'url' => route('tenant.signatures.print', ['acme', $result->signatureId])])
            ->missing('agreementActa.stroke')->missing('agreementActa.text'));

    $bob = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    agreementAccepted($bob->id);
    $this->actingAs($hr)->get(route('tenant.attendance.people.show', ['acme', $bob->id]))
        ->assertInertia(fn (AssertableInertia $page) => $page->where('agreementVersion', 1)->where('agreementWithBadge', false)->where('agreementActa', null));
});

it('counts nobody in a company without people, and writes no agreement just to count', function (): void {
    workIn(Tenant::factory()->create());

    expect(agreementSource()->pendingCount())->toBe(0)
        ->and(AttendanceAgreement::query()->count())->toBe(0);
});
