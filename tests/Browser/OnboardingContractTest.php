<?php

declare(strict_types=1);

use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Onboarding\OnboardingFileFactory;

// «Contrato» (artboards contrato and estado-contrato-bloqueado): light and dark, on a desktop and on a phone, and on paper.
$looks = [
    'light' => [false, false],
    'dark' => [true, false],
    'light, phone' => [false, true],
    'dark, phone' => [true, true],
];

/**
 * A hire by hand whose contract RH wrote whole and whose person gave their data, except the day and place of payment when
 * `$complete` is false. Returns the address of the contract.
 */
function contractBrowserSetup(object $test, bool $complete = true): string
{
    $url = signInToPanel();
    $tenant = Tenant::query()->where('slug', 'acme')->firstOrFail();
    $tenant->update(['legal_name' => 'Aceros del Norte, S.A. de C.V.']);
    workIn($tenant);
    $center = WorkCenter::factory()->for($tenant)->create(['name' => 'CEDIS Escobedo', 'municipality' => 'Escobedo', 'state' => MexicanState::NuevoLeon]);
    $person = $test->person = Employee::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Gerardo Treviño Flores', 'email' => 'gerardo@acme.mx', 'job_title' => 'Técnico de mantenimiento', 'hired_on' => '2026-12-01', 'gender' => null]);
    $test->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $tenant->id, 'employee_id' => $person->id]);
    resolve(IdentityDocuments::class)->record($person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    EmploymentContract::query()->create(['tenant_id' => $tenant->id, 'onboarding_file_id' => $test->file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L.', 'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 100]],
        'contract_type' => 'indefinite', 'probation_days' => 30, 'services' => "Mantenimiento preventivo de montacargas.\nRevisión de tableros.", 'schedule' => 'Diurna de 48 horas a la semana.',
        'salary_cents' => 2_000_000, 'salary_unit' => 'MONTH', ...($complete ? ['pay_day' => 'Por quincena', 'pay_place' => 'por transferencia'] : [])]);

    return "{$url}/onboarding/files/{$test->file->id}/contract";
}

it('shows the contract ready to print', function (bool $dark, bool $mobile): void {
    visitPage('onboarding/contract-print', contractBrowserSetup($this), $dark, $mobile)
        ->assertSee('Listo para imprimir')
        ->assertSee('Contrato individual de trabajo por tiempo indeterminado')
        ->assertSee('La firma en papel es la que vale ante la autoridad laboral.')
        ->assertSee('Imprimir contrato');
})->with($looks);

it('shows which fraction is missing and does not print', function (bool $dark, bool $mobile): void {
    visitPage('onboarding/contract-print', contractBrowserSetup($this, complete: false), $dark, $mobile)
        ->assertSee('Falta 1 fracción')
        ->assertSee('Falta la fracción VII: el día y el lugar de pago.')
        ->assertSee('Falta el día y el lugar de pago')
        // The badge of a fraction says only «Falta»; what it misses goes under its name.
        ->assertScript('() => [...document.querySelectorAll(\'[aria-label="Fracciones del artículo 25"] [data-slot="badge"]\')].every((badge) => ["Listo", "Falta"].includes(badge.textContent))', true)
        ->assertDontSee('Imprimir contrato');
})->with($looks);

it('counts every fraction that is missing in the header', function (): void {
    $url = contractBrowserSetup($this, complete: false);
    EmploymentContract::query()->where('onboarding_file_id', $this->file->id)->update(['beneficiaries' => null]);

    visitPage('onboarding/contract-print', $url)
        ->assertSee('Faltan 2 fracciones')
        ->assertDontSee('Falta un dato');
});

it('print page renders with the letterhead', function (): void {
    $page = visitPage('onboarding/contract-print', contractBrowserSetup($this));
    assertPrintLetterhead($page, 'CEDIS Escobedo');

    // On paper: only the sheet; no notice, no button.
    $page->assertScript('() => document.querySelector(\'[data-slot="notice"]\').checkVisibility()', false)
        ->assertScript('() => [...document.querySelectorAll("main button")].every((button) => !button.checkVisibility())', true)
        ->assertScript('() => document.querySelector(\'[aria-label="Hoja del contrato"]\').innerText.includes("Gerardo Treviño Flores\nLa persona trabajadora")', true)
        // A vacancy's description keeps its lines on paper.
        ->assertScript('() => document.querySelector(\'[aria-label="Hoja del contrato"]\').innerText.includes("Mantenimiento preventivo de montacargas.\nRevisión de tableros.")', true);
});

it('completes the day and place of payment, and then it prints', function (): void {
    visitPage('onboarding/contract-print', contractBrowserSetup($this, complete: false))
        ->press('Completar contrato')
        ->fill('pay_day', 'Por quincena, los días 15 y último de cada mes')
        ->fill('pay_place', 'por transferencia a su cuenta')
        ->press('Guardar contrato')
        ->assertSee('Contrato actualizado.')
        ->assertSee('Listo para imprimir')
        ->assertSee('Por quincena, los días 15 y último de cada mes, por transferencia a su cuenta.');
});

it('lets the person read their contract in «Mi ingreso» and says what the acknowledgement is', function (bool $dark, bool $mobile): void {
    contractBrowserSetup($this);
    $enter = enteringProvedTo($this->person->id, 'Mi ingreso');

    visitPage('onboarding/portal/mine', '/me/acme', $dark, $mobile, fn ($pending) => openPath($enter($pending), '/me/acme/onboarding')->waitForText('4. Su contrato'))
        ->assertSee('Le falta el acuse de su contrato.')
        ->assertSee('Por tiempo indeterminado')
        ->assertSee('Este acuse confirma que recibió y leyó su contrato; no sustituye su firma en papel.')
        // Entered with a code, without a key: where to create one before signing.
        ->assertSee('Para firmar el acuse necesita su llave de acceso.')
        ->assertPresent('a[href$="/me/acme/key"]')
        ->assertDontSee('Firmar acuse con mi llave')
        ->assertDontSee('Mantenimiento preventivo de montacargas.')
        ->press('Leer mi contrato')
        ->assertSee('Técnico de mantenimiento: Mantenimiento preventivo de montacargas.');
})->with([
    'light, phone' => [false, true],
    'dark' => [true, false],
]);

it('asks the person for the acknowledgement in their portal', function (): void {
    Illuminate\Support\Facades\Notification::fake();

    visitPage('onboarding/contract-print', contractBrowserSetup($this))
        ->press('Pedir el acuse en su portal')
        ->assertSee('Le pedimos el acuse por correo.');

    Illuminate\Support\Facades\Notification::assertSentOnDemand(App\Modules\Onboarding\Notifications\ContractAcknowledgementRequested::class);
});

it('opens the printed contract as a sheet of its own, with its lines kept and nothing the policy of the page blocks', function (): void {
    visit(contractBrowserSetup($this).'/print')
        ->assertSee('Contrato individual de trabajo por tiempo indeterminado')
        ->assertScript('() => document.querySelector("main").innerText.includes("Mantenimiento preventivo de montacargas.\nRevisión de tableros.")', true)
        ->assertScript('() => document.querySelector("main").innerText.includes("Gerardo Treviño Flores\nLa persona trabajadora")', true)
        ->assertNoJavaScriptErrors()
        ->assertScript(cspViolations(), '[]');
});
