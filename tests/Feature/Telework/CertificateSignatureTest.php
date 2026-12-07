<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Telework\Actions\DeclareApplicability;
use App\Modules\Telework\Http\Controllers\CertificateController;
use App\Modules\Telework\Models\TeleworkProfile;
use App\Modules\Telework\Support\CertificateSignableSource;
use App\Modules\Telework\Support\VisibleCenters;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;

mutates(CertificateSignableSource::class, DeclareApplicability::class, CertificateController::class, VisibleCenters::class);

/*
 * The certificate that NOM-037 does not apply (spec «Firma por documento» §7) is signed by whoever declared it, in the panel,
 * with a stroke and the account's key. The declaration takes effect as before: signing its certificate is a step apart, and
 * declaring again leaves the certificate unsigned.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Servicios S.A. de C.V.', 'rfc' => 'ASE010101AB1']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $this->rita = memberOf($this->tenant, TenantRole::Hr);
    $this->profile = resolve(DeclareApplicability::class)->handle($this->center->id, false, $this->rita->id);
});

function teleworkCertificates(): CertificateSignableSource
{
    return resolve(CertificateSignableSource::class);
}

it('hands out the certificate as a document of whoever declared it: the center, the day and what was declared, never at the tablet', function (): void {
    $this->actingAs($this->rita);
    $document = teleworkCertificates()->find('telework.certificate', $this->profile->id, Signer::account($this->rita->id));

    expect(teleworkCertificates()->kinds())->toBe(['telework.certificate'])
        ->and(teleworkCertificates()->ability())->toBe('view-telework')
        ->and($document?->reference)->toBe($this->profile->id)
        ->and($document?->title)->toBe('Constancia de que NOM-037 no aplica · Oficinas Monterrey')
        ->and($document?->text)->toContain('Oficinas Monterrey')
        ->and($document?->text)->toContain('Declarado el 1 de marzo de 2026')
        ->and($document?->text)->toContain(CertificateSignableSource::STATEMENT)
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeFalse()
        ->and($document?->unsignedUrl)->toBeNull()
        ->and($document?->returnUrl)->toBe(route('tenant.telework.certificate', ['acme', $this->center->id]));
});

it('the declarer signs the «no aplica» certificate', function (): void {
    $this->actingAs($this->rita)->get(route('tenant.telework.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signUrl', PanelSigning::urls('acme', 'telework.certificate', $this->profile->id)['show'])->where('acta', null));

    PanelSigning::sign($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk();

    $acta = Signature::query()->sole();
    expect($acta->kind)->toBe('telework.certificate')
        ->and($acta->signer_user_id)->toBe($this->rita->id)
        ->and($this->profile->refresh()->certificate_signature_id)->toBe($acta->id);
    $this->get(route('tenant.telework.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signUrl', null)
        ->where('acta.folio', SignatureFolio::of($acta))
        ->where('acta.levelLabel', 'Firmado con su llave')
        ->where('acta.actaUrl', route('tenant.signatures.print', ['acme', $acta->id]))
        ->has('acta.signedAt'));
    $this->get(route('tenant.telework.certificate.print', ['acme', $this->center->id]))->assertOk()
        ->assertSee('Firmado con su llave')->assertSee(SignatureFolio::of($acta))->assertSee('se verifica con su folio y su código QR')
        ->assertDontSee('Nombre y firma de quien declara');
});

it('declaring again clears the certificate\'s acta', function (): void {
    PanelSigning::sign($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk();

    $profile = resolve(DeclareApplicability::class)->handle($this->center->id, false, $this->rita->id);

    expect($profile->refresh()->certificate_signature_id)->toBeNull()
        ->and(teleworkCertificates()->find('telework.certificate', $this->profile->id, Signer::account($this->rita->id)))->not->toBeNull();
    $this->actingAs($this->rita)->get(route('tenant.telework.certificate.print', ['acme', $this->center->id]))->assertSee('Nombre y firma de quien declara');
});

it('a certificate declared again between reading and signing is not signed', function (): void {
    // Read a few seconds before midnight in Mexico City, declared again just after: the day in the text changes.
    $this->travelTo('2026-03-02 05:59:50');
    $device = PanelSigning::passkey($this->rita);
    $begun = PanelSigning::begin($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk()->json();
    $this->travelTo('2026-03-02 06:00:10');
    resolve(DeclareApplicability::class)->handle($this->center->id, false, $this->rita->id);

    PanelSigning::complete($this->rita, 'acme', 'telework.certificate', $this->profile->id, $device, $begun)->assertStatus(409)->assertJson(['reason' => 'changed']);

    expect(Signature::query()->count())->toBe(0)->and($this->profile->refresh()->certificate_signature_id)->toBeNull();
});

it('asks it only of whoever declared, while it is unsigned and NOM-037 does not apply there', function (string $case): void {
    $this->actingAs($this->rita);
    $signer = Signer::account($this->rita->id);
    $reference = $this->profile->id;
    $answer = [];
    match ($case) {
        'another account' => $signer = Signer::account(memberOf($this->tenant, TenantRole::Owner)->id),
        'a person' => $signer = Signer::person('6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'),
        'an answer' => $answer = ['agree' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'someone teleworks' => resolve(DeclareApplicability::class)->handle($this->center->id, true, $this->rita->id),
        'someone registered since' => TeleworkerFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'employee_id' => EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id])->id]),
        'signed' => $this->profile->forceFill(['certificate_signature_id' => '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'])->save(),
        'the center archived' => $this->center->forceFill(['archived_at' => now()])->save(),
        'NOM-037 stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = TeleworkProfile::factory()->create(['has_teleworkers' => false, 'declared_by' => $this->rita->id])->id,
    };

    expect(teleworkCertificates()->find('telework.certificate', $reference, $signer, $answer))->toBeNull();
})->with(['another account', 'a person', 'an answer', 'an uppercase reference', 'someone teleworks', 'someone registered since', 'signed', 'the center archived', 'NOM-037 stopped', 'another company']);

it('offers to sign only to whoever declared, and keeps the stroke and the acta text out of the page', function (): void {
    $owner = memberOf($this->tenant, TenantRole::Owner);
    $this->actingAs($owner)->get(route('tenant.telework.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page->where('signUrl', null));
    PanelSigning::sign($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk();
    $acta = Signature::query()->sole();

    $props = json_encode($this->actingAs($owner)->get(route('tenant.telework.certificate', ['acme', $this->center->id]))->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->not->toContain('strokes')->not->toContain($acta->verification_code)->toContain(SignatureFolio::of($acta));
});

it('lists the certificate waiting for its declarer, and counts the unsigned ones of the company', function (): void {
    $this->actingAs($this->rita);

    expect(array_map(fn ($document) => $document->reference, teleworkCertificates()->pendingFor(Signer::account($this->rita->id))))->toBe([$this->profile->id])
        ->and(teleworkCertificates()->pendingFor(Signer::account(memberOf($this->tenant, TenantRole::Owner)->id)))->toBe([])
        ->and(teleworkCertificates()->pendingFor(Signer::person('6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b')))->toBe([])
        ->and(teleworkCertificates()->pendingCount())->toBe(1);

    PanelSigning::sign($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk();

    expect(teleworkCertificates()->pendingCount())->toBe(0);
});

it('prints the acta only to an account that may see its center', function (): void {
    PanelSigning::sign($this->rita, 'acme', 'telework.certificate', $this->profile->id)->assertOk();
    $acta = Signature::query()->sole();
    $other = WorkCenter::factory()->for($this->tenant)->create();
    $member = memberOf($this->tenant, TenantRole::Committee);
    App\Modules\Telework\Models\CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $other->id, 'user_id' => $member->id]);

    $this->actingAs(memberOf($this->tenant, TenantRole::Owner))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs($member)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
    expect(teleworkCertificates()->mayPrint('telework.document', $this->profile->id, $member->id))->toBeFalse();
});
