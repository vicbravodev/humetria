<?php

declare(strict_types=1);

use App\Modules\Seating\Actions\DeclareProfile;
use App\Modules\Seating\Enums\Sector;
use App\Modules\Seating\Http\Controllers\CertificateController;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\CertificateSignableSource;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;

mutates(CertificateSignableSource::class, DeclareProfile::class, CertificateController::class);

/*
 * The certificate that Ley Silla does not apply (spec «Firma por documento» §7) is signed by whoever declared it, in the
 * panel, with a stroke and the account's key. The declaration takes effect as before: signing its certificate is a step apart,
 * and declaring again leaves the certificate unsigned.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Servicios S.A. de C.V.', 'rfc' => 'ASE010101AB1']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $this->rita = memberOf($this->tenant, TenantRole::Hr);
    $this->profile = resolve(DeclareProfile::class)->handle($this->center->id, null, true, null, $this->rita->id);
});

function certificateSource(): CertificateSignableSource
{
    return resolve(CertificateSignableSource::class);
}

it('hands out the certificate as a document of whoever declared it: the center, the day and what was declared, never at the tablet', function (): void {
    $document = certificateSource()->find('seating.certificate', $this->profile->id, Signer::account($this->rita->id));

    expect(certificateSource()->kinds())->toBe(['seating.certificate'])
        ->and(certificateSource()->ability())->toBe('view-seating')
        ->and($document?->reference)->toBe($this->profile->id)
        ->and($document?->title)->toBe('Constancia de que Ley Silla no aplica · Oficinas Monterrey')
        ->and($document?->text)->toContain('Oficinas Monterrey')
        ->and($document?->text)->toContain('Declarado el 1 de marzo de 2026')
        ->and($document?->text)->toContain('Se declaró que en este centro de trabajo nadie hace su trabajo de pie durante su jornada laboral.')
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeFalse()
        ->and($document?->unsignedUrl)->toBeNull()
        ->and($document?->returnUrl)->toBe(route('tenant.seating.certificate', ['acme', $this->center->id]));
});

it('the declarer signs the «no aplica» certificate', function (): void {
    $this->actingAs($this->rita)->get(route('tenant.seating.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signUrl', PanelSigning::urls('acme', 'seating.certificate', $this->profile->id)['show'])->where('acta', null));

    PanelSigning::sign($this->rita, 'acme', 'seating.certificate', $this->profile->id)->assertOk();

    $acta = Signature::query()->sole();
    expect($acta->kind)->toBe('seating.certificate')
        ->and($acta->signer_user_id)->toBe($this->rita->id)
        ->and($this->profile->refresh()->certificate_signature_id)->toBe($acta->id);
    $this->get(route('tenant.seating.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signUrl', null)
        ->where('acta.folio', SignatureFolio::of($acta))
        ->where('acta.levelLabel', 'Firmado con su llave')
        ->where('acta.actaUrl', route('tenant.signatures.print', ['acme', $acta->id]))
        ->has('acta.signedAt'));
    $this->get(route('tenant.seating.certificate.print', ['acme', $this->center->id]))->assertOk()
        ->assertSee('Firmado con su llave')->assertSee(SignatureFolio::of($acta))->assertSee('se verifica con su folio y su código QR')
        ->assertDontSee('Nombre y firma de quien declara');
});

it('declaring the profile again clears the certificate\'s acta', function (): void {
    PanelSigning::sign($this->rita, 'acme', 'seating.certificate', $this->profile->id)->assertOk();

    $profile = resolve(DeclareProfile::class)->handle($this->center->id, null, true, 'Lo revisamos otra vez.', $this->rita->id);

    expect($profile->refresh()->certificate_signature_id)->toBeNull()
        ->and(certificateSource()->find('seating.certificate', $this->profile->id, Signer::account($this->rita->id)))->not->toBeNull();
    $this->actingAs($this->rita)->get(route('tenant.seating.certificate.print', ['acme', $this->center->id]))->assertSee('Nombre y firma de quien declara');
});

it('a certificate declared again between reading and signing is not signed', function (): void {
    // Read a few seconds before midnight in Mexico City, declared again just after: the day in the text changes.
    $this->travelTo('2026-03-02 05:59:50');
    $device = PanelSigning::passkey($this->rita);
    $begun = PanelSigning::begin($this->rita, 'acme', 'seating.certificate', $this->profile->id)->assertOk()->json();
    $this->travelTo('2026-03-02 06:00:10');
    resolve(DeclareProfile::class)->handle($this->center->id, null, true, null, $this->rita->id);

    PanelSigning::complete($this->rita, 'acme', 'seating.certificate', $this->profile->id, $device, $begun)->assertStatus(409)->assertJson(['reason' => 'changed']);

    expect(Signature::query()->count())->toBe(0)->and($this->profile->refresh()->certificate_signature_id)->toBeNull();
});

it('asks it only of whoever declared, while it is unsigned and Ley Silla does not apply there', function (string $case): void {
    $signer = Signer::account($this->rita->id);
    $reference = $this->profile->id;
    $answer = [];
    match ($case) {
        'another account' => $signer = Signer::account(memberOf($this->tenant, TenantRole::Owner)->id),
        'a person' => $signer = Signer::person('6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'),
        'an answer' => $answer = ['agree' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'someone works standing' => resolve(DeclareProfile::class)->handle($this->center->id, Sector::Services, false, null, $this->rita->id),
        'a position registered since' => StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]),
        'signed' => $this->profile->forceFill(['certificate_signature_id' => '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'])->save(),
        'Ley Silla stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = SeatingProfile::factory()->create(['sector' => null, 'no_standing_positions' => true, 'declared_by' => $this->rita->id])->id,
    };

    expect(certificateSource()->find('seating.certificate', $reference, $signer, $answer))->toBeNull();
})->with(['another account', 'a person', 'an answer', 'an uppercase reference', 'someone works standing', 'a position registered since', 'signed', 'Ley Silla stopped', 'another company']);

it('offers to sign only to whoever declared, and keeps the stroke and the acta text out of the page', function (): void {
    $owner = memberOf($this->tenant, TenantRole::Owner);
    $this->actingAs($owner)->get(route('tenant.seating.certificate', ['acme', $this->center->id]))->assertInertia(fn (Assert $page) => $page->where('signUrl', null));
    PanelSigning::sign($this->rita, 'acme', 'seating.certificate', $this->profile->id)->assertOk();
    $acta = Signature::query()->sole();

    $props = json_encode($this->actingAs($owner)->get(route('tenant.seating.certificate', ['acme', $this->center->id]))->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->not->toContain('strokes')->not->toContain($acta->verification_code)->toContain(SignatureFolio::of($acta));
});

it('lists the certificate waiting for its declarer, and counts the unsigned ones of the company', function (): void {
    expect(array_map(fn ($document) => $document->reference, certificateSource()->pendingFor(Signer::account($this->rita->id))))->toBe([$this->profile->id])
        ->and(certificateSource()->pendingFor(Signer::account(memberOf($this->tenant, TenantRole::Owner)->id)))->toBe([])
        ->and(certificateSource()->pendingFor(Signer::person('6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b')))->toBe([])
        ->and(certificateSource()->pendingCount())->toBe(1);

    PanelSigning::sign($this->rita, 'acme', 'seating.certificate', $this->profile->id)->assertOk();

    expect(certificateSource()->pendingCount())->toBe(0);
});

it('keeps no acta of a certificate signed in between', function (): void {
    $document = certificateSource()->find('seating.certificate', $this->profile->id, Signer::account($this->rita->id));
    $this->profile->forceFill(['certificate_signature_id' => '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'])->save();

    expect($document)->not->toBeNull()
        ->and(certificateSource()->signed($document, Signer::account($this->rita->id), '0b6e5c1a-2d3f-4a5b-8c7d-9e0f1a2b3c4d'))->toBeFalse()
        ->and($this->profile->refresh()->certificate_signature_id)->toBe('6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b');
});

it('counts no certificate the company waits for while Ley Silla is stopped', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(certificateSource()->pendingCount())->toBe(0);
});
