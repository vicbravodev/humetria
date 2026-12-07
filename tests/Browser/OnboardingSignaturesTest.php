<?php

declare(strict_types=1);

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Support\ContractSheet;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Onboarding\OnboardingFileFactory;

/*
 * The acknowledgement of the contract is an acta of signature (spec «Firma por documento» §7): a person with a key reads and
 * signs it from «Mi ingreso»; once signed, «Mi ingreso» links to their acta, and RH reads in «Contrato» the level and the
 * folio of the acta, on a phone too.
 */
$looks = ['light' => [false, false], 'dark' => [true, false], 'phone' => [false, true]];

/** Gerardo's whole contract in his open file, signed with an acta or not yet. Gives the person, the file and the acta. */
function onboardingSignedContract(Tenant $tenant, bool $signed): array
{
    $tenant->update(['legal_name' => 'Aceros del Norte, S.A. de C.V.']);
    workIn($tenant);
    $center = WorkCenter::factory()->for($tenant)->create(['name' => 'CEDIS Escobedo', 'municipality' => 'Escobedo', 'state' => MexicanState::NuevoLeon]);
    $person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@acme.mx', 'job_title' => 'Técnico de mantenimiento', 'hired_on' => '2026-12-01']);
    $file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $person->id]);
    resolve(IdentityDocuments::class)->record($person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    $contract = EmploymentContract::query()->create(['tenant_id' => $tenant->id, 'onboarding_file_id' => $file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L.', 'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 100]],
        'contract_type' => 'indefinite', 'probation_days' => 30, 'services' => 'Mantenimiento preventivo de montacargas.', 'schedule' => 'Diurna de 48 horas a la semana.',
        'salary_cents' => 2_000_000, 'salary_unit' => 'MONTH', 'pay_day' => 'Por quincena', 'pay_place' => 'por transferencia']);
    $acta = null;

    if ($signed) {
        $draft = resolve(ContractSheet::class)->for($file);
        $acta = Signature::factory()->create(['tenant_id' => $tenant->id, 'kind' => 'onboarding.contract', 'reference' => $file->id, 'signer_employee_id' => $person->id, 'signer_name' => $person->name]);
        $contract->update(['acknowledged_signature_id' => $acta->id, 'acknowledged_at' => now(), 'acknowledged_sha256' => $draft->sha256(), 'acknowledged_text' => $draft->text()]);
    }

    return ['person' => $person, 'file' => $file, 'acta' => $acta];
}

it('offers a person with a key to read and sign the acknowledgement of their contract', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    ['person' => $person] = onboardingSignedContract($tenant, signed: false);
    $enter = enteringProvedTo($person->id, 'Mi ingreso');
    // Proved with a code first; then their key, which the page reads on opening.
    $withKey = function ($pending) use ($enter, $tenant, $person) {
        $page = $enter($pending);
        WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $person->id]);

        return openPath($page, '/me/acme/onboarding')->waitForText('4. Su contrato');
    };

    visitPage('onboarding/portal/mine', '/me/acme', $dark, $mobile, $withKey)
        ->assertSee('Leer y firmar')
        ->assertSee('Va a trazar su firma y confirmarla con su llave.')
        ->assertSee('Este acuse confirma que recibió y leyó su contrato; no sustituye su firma en papel.')
        ->assertDontSee('Queda como confirmación sin firma.')
        ->assertDontSee('Firmar acuse con mi llave');
})->with($looks);

it('links «Mi ingreso» to the acta of the signed acknowledgement', function (bool $dark, bool $mobile): void {
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    ['person' => $person, 'acta' => $acta] = onboardingSignedContract($tenant, signed: true);
    $enter = enteringProvedTo($person->id, 'Mi ingreso');

    $page = visitPage('onboarding/portal/mine', '/me/acme', $dark, $mobile, fn ($pending) => openPath($enter($pending), '/me/acme/onboarding')->waitForText('4. Su contrato'))
        ->assertSee('Ya firmó el acuse de este contrato.')
        ->assertPresent("a[href$=\"/me/acme/actas/{$acta?->id}/print\"]");

    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue();
})->with($looks);

it('says in «Contrato», on a phone too, the level and the folio of the acta, without clipping them', function (bool $dark, bool $mobile): void {
    $url = signInToPanel();
    ['file' => $file, 'acta' => $acta] = onboardingSignedContract(Tenant::query()->where('slug', 'acme')->firstOrFail(), signed: true);

    $page = visitPage('onboarding/contract-print', "{$url}/onboarding/files/{$file->id}/contract", $dark, $mobile)
        ->assertSee('Firmado con su llave · folio '.SignatureFolio::of($acta ?? throw new LogicException))
        ->assertSee('Ver el acta')
        ->assertPresent("a[href$=\"/actas/{$acta->id}/print\"]");

    // The folio and the link each stay on one line.
    expect($page->script('() => document.documentElement.scrollWidth <= window.innerWidth'))->toBeTrue()
        ->and($page->script("() => [...document.querySelectorAll('.whitespace-nowrap')].filter((one) => /folio|Ver el acta/.test(one.textContent)).every((one) => one.getBoundingClientRect().height < 1.5 * parseFloat(getComputedStyle(one).lineHeight))"))->toBeTrue();
})->with($looks);
