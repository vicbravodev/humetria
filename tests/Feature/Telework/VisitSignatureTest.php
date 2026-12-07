<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Actions\ConfirmVisitAuthorization;
use App\Modules\Telework\Http\Controllers\PortalController;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Support\VisitSignableSource;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Database\Factories\Telework\VisitAuthorizationFactory;
use Database\Factories\Telework\WorkplaceFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PortalSigning;

mutates(VisitSignableSource::class, ConfirmVisitAuthorization::class, PortalController::class);

/*
 * The person's authorization of a visit of the Comisión to their workplace is signed (spec «Firma por documento» §7): they
 * read what they authorize, draw the signature and confirm with their key, from their phone, never at the tablet. Without a
 * key, the confirmation without a signature of before.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-10 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Ruiz']);
    $this->center = WorkCenter::query()->findOrFail($this->ana->work_center_id);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $teleworker = TeleworkerFactory::new()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->center->id]);
    $this->workplace = WorkplaceFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $teleworker->id, 'street' => 'Calle Hidalgo', 'exterior_number' => '45', 'interior_number' => null, 'neighborhood' => 'Centro', 'municipality' => 'Querétaro', 'state' => 'QUE']);
    $this->visit = VisitAuthorizationFactory::new()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $this->workplace->id, 'requested_at' => '2026-03-09 16:30:00']);
});

function visitSource(): VisitSignableSource
{
    return resolve(VisitSignableSource::class);
}

it('hands out the authorization as the sentence the person signs, never at the tablet', function (): void {
    $found = visitSource()->find('telework.visit', $this->visit->id, Signer::person($this->ana->id));

    expect(visitSource()->kinds())->toBe(['telework.visit'])
        ->and(visitSource()->ability())->toBe('view-telework')
        ->and($found?->reference)->toBe($this->visit->id)
        ->and($found?->title)->toBe('Autorización de visita a su lugar de trabajo')
        ->and($found?->text)->toBe('Autorizo la visita de la Comisión de Seguridad e Higiene a mi lugar de trabajo en Calle Hidalgo 45, Centro, Querétaro, Querétaro, que me pidió el 9 de marzo de 2026 a las 10:30, para revisar que cumpla con la NOM-037-STPS-2023.')
        ->and($found?->withStroke)->toBeTrue()
        ->and($found?->onTablet)->toBeFalse()
        ->and($found?->unsignedUrl)->toBe(route('portal.telework.show', 'acme'))
        ->and($found?->returnUrl)->toBe(route('portal.telework.show', 'acme'));
});

it('a person signs the authorization of a visit: the acta and the authorization go together', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', true)->where('pending.visits.0.signUrl', PortalSigning::urls('acme', 'telework.visit', $this->visit->id)['show']));
    Log::spy();

    PortalSigning::sign($this->ana, $slug, 'telework.visit', $this->visit->id, $phone)->assertOk();

    $acta = Signature::query()->sole();
    $this->visit->refresh();
    expect($acta->kind)->toBe('telework.visit')
        ->and($this->visit->signature_id)->toBe($acta->id)
        ->and($this->visit->confirmed_at?->toIso8601String())->toBe('2026-03-10T18:00:00+00:00')
        ->and($this->visit->confirmed_ip)->toBeNull()
        ->and($this->visit->authorized())->toBeTrue();
    Log::shouldHaveReceived('info')->with('telework.visit_authorization_confirmed', ['visit_authorization_id' => $this->visit->id, 'workplace_id' => $this->workplace->id, 'signature_id' => $acta->id])->once();
    expect(visitSource()->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('asks it only of the person whose workplace it is, while it waits and NOM-037 is in use', function (string $case): void {
    $reference = $this->visit->id;
    $signer = Signer::person($this->ana->id);
    $answer = [];
    match ($case) {
        'another person' => $signer = Signer::person(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id),
        'an account' => $signer = Signer::account($this->hr->id),
        'an answer' => $answer = ['received' => '1'],
        'an uppercase reference' => $reference = strtoupper($reference),
        'authorized' => $this->visit->forceFill(['confirmed_at' => now()])->save(),
        'on paper' => $this->visit->forceFill(['document_path' => 'visits/firmada.pdf'])->save(),
        'cancelled' => $this->visit->forceFill(['cancelled_at' => now(), 'cancelled_by' => $this->hr->id])->save(),
        'the workplace retired' => $this->workplace->forceFill(['retired_at' => now()])->save(),
        'the person left' => $this->ana->forceFill(['deactivated_at' => now()])->save(),
        'NOM-037 stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = VisitAuthorizationFactory::new()->create()->id,
    };

    expect(visitSource()->find('telework.visit', $reference, $signer, $answer))->toBeNull();
})->with(['another person', 'an account', 'an answer', 'an uppercase reference', 'authorized', 'on paper', 'cancelled', 'the workplace retired', 'the person left', 'NOM-037 stopped', 'another company']);

it('lets a person without a key authorize without a signature, and sends one with a key to sign', function (): void {
    PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);

    $this->post(route('portal.visits.confirm', [$slug, $this->visit->id]))->assertStatus(409);

    expect($this->visit->refresh()->confirmed_at)->toBeNull()
        ->and(visitSource()->pendingCount())->toBe(1);
});

it('prints the acta only to RH and the Comisión of the workplace\'s center', function (): void {
    $phone = PortalSigning::phone($this->ana);
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.visit', $this->visit->id, $phone)->assertOk();
    $acta = Signature::query()->sole();
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);
    $other = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id, 'user_id' => $other->id]);

    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs($cora)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs($other)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
});

it('keeps nothing when the person authorized in between: the acta goes with the authorization or not at all', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    $begun = PortalSigning::begin($slug, 'telework.visit', $this->visit->id)->assertOk()->json();
    resolve(ConfirmVisitAuthorization::class)->byEmployee($this->ana->id, $this->visit->id, '203.0.113.9');

    PortalSigning::complete($this->ana, $slug, 'telework.visit', $this->visit->id, $phone, $begun)->assertStatus(409);

    $this->visit->refresh();
    expect(Signature::query()->count())->toBe(0)
        ->and($this->visit->signature_id)->toBeNull()
        ->and($this->visit->confirmed_ip)->toBe('203.0.113.9');
});

it('refuses to record an acta once the authorization can no longer take it, and changes nothing', function (string $case): void {
    $found = visitSource()->find('telework.visit', $this->visit->id, Signer::person($this->ana->id)) ?? throw new LogicException('Not handed out.');
    match ($case) {
        'authorized' => resolve(ConfirmVisitAuthorization::class)->byEmployee($this->ana->id, $this->visit->id, '203.0.113.9'),
        'cancelled' => $this->visit->forceFill(['cancelled_at' => now(), 'cancelled_by' => $this->hr->id])->save(),
    };
    $before = $this->visit->refresh()->only(['confirmed_at', 'confirmed_ip', 'signature_id']);

    expect(visitSource()->signed($found, Signer::person($this->ana->id), '00000000-0000-4000-8000-000000000001'))->toBeFalse()
        ->and($this->visit->refresh()->only(['confirmed_at', 'confirmed_ip', 'signature_id']))->toEqual($before);
})->with(['authorized', 'cancelled']);

it('shows the Comisión how the visit was authorized: an acta by its level and folio, with the link to print it', function (): void {
    $phone = PortalSigning::phone($this->ana);
    PortalSigning::sign($this->ana, asPerson($this->ana->id), 'telework.visit', $this->visit->id, $phone)->assertOk();
    $acta = Signature::query()->sole();
    $unsigned = VisitAuthorizationFactory::new()->confirmed()->create(['tenant_id' => $this->tenant->id, 'workplace_id' => $this->workplace->id, 'requested_at' => '2026-03-01 16:00:00']);
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);
    $application = Database\Factories\Telework\ChecklistApplicationFactory::new()->submitted()->create(['workplace_id' => $this->workplace->id]);

    $this->actingAs($cora)->get(route('tenant.telework.reviews.show', ['acme', $application->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('review.authorizations.0.id', $this->visit->id)
        ->where('review.authorizations.0.acta', ['label' => 'Firmado con su llave · folio '.App\Modules\Signatures\Support\SignatureFolio::of($acta), 'url' => route('tenant.signatures.print', ['acme', $acta->id])])
        ->where('review.authorizations.1.id', $unsigned->id)
        ->where('review.authorizations.1.acta', null));
    $this->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
});
