<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Onboarding\Models\EmploymentContract;
use App\Modules\Onboarding\Support\ContractSheet;
use App\Modules\Organization\Contracts\IdentityDocuments;
use App\Modules\Organization\Data\IdentityDocumentsData;
use App\Modules\Organization\Models\Employee;
use App\Modules\Recruitment\Contracts\HiredOffers;
use App\Modules\Recruitment\Data\HiredOfferData;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\OnboardingFileFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

// The printed contract of art. 25 LFT: a sheet of its own with the text exactly as the server writes it (title, who celebrates
// it, fractions I to X with their line breaks, where it is signed) and the two lines to sign. It prints only when whole.

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-11-27 18:00:00', 'UTC'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte', 'legal_name' => 'Aceros del Norte, S.A. de C.V.', 'rfc' => 'ANO050311KJ2']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    $center = WorkCenter::factory()->for($this->a)->create(['name' => 'CEDIS Escobedo', 'street' => 'Carretera a Colombia', 'exterior_number' => 'km 9.5', 'neighborhood' => 'Industrial', 'postal_code' => '66050', 'municipality' => 'Escobedo', 'state' => MexicanState::NuevoLeon]);
    $person = Employee::factory()->create(['tenant_id' => $this->a->id, 'work_center_id' => $center->id, 'name' => 'Gerardo Treviño Flores', 'job_title' => 'Técnico de mantenimiento', 'hired_on' => '2026-12-01', 'gender' => null, 'area_id' => null]);
    $this->file = OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $person->id]);
    resolve(IdentityDocuments::class)->record($person->id, new IdentityDocumentsData('GODE561231HDFRRN00', 'HEGG560427AB1', '12345678903'));
    EmploymentContract::query()->create(['tenant_id' => $this->a->id, 'onboarding_file_id' => $this->file->id, 'marital_status' => 'single', 'nationality' => 'Mexicana',
        'address' => 'Río Bravo 214, Valle del Mezquital, Apodaca, N.L., 66632', 'pay_day' => 'Por quincena, los días 15 y último de cada mes', 'pay_place' => 'por transferencia a la cuenta que la persona designó',
        'beneficiaries' => [['name' => 'María Flores Garza', 'relationship' => 'Madre', 'percent' => 60], ['name' => 'Luis Treviño Flores', 'relationship' => 'Hermano', 'percent' => 40]]]);
    $offer = new HiredOfferData(jobTitle: 'Técnico de mantenimiento', workCenterId: $center->id, salaryCents: 2_000_000, salaryUnit: 'MONTH', startOn: CarbonImmutable::parse('2026-12-01'), contractType: 'indefinite',
        probationDays: 30, conditions: "Vales de despensa del 10 % del salario.\nFondo de ahorro del 5 %.", managementOrSpecialist: false, schedule: 'Diurna de 48 horas a la semana, de lunes a sábado de 7:00 a 15:00.',
        description: 'Mantenimiento preventivo y correctivo de montacargas y bandas transportadoras.', workMode: 'onsite');
    app()->instance(HiredOffers::class, new readonly class($offer) implements HiredOffers
    {
        public function __construct(private ?HiredOfferData $offer) {}

        public function forEmployee(string $employeeId): ?HiredOfferData
        {
            return $this->offer;
        }
    });
    $this->url = route('tenant.onboarding.contract.print', [$this->a, $this->file->id]);
});

it('prints the text of the contract exactly as the server writes it, every fraction and its line breaks, and the two lines to sign', function (): void {
    $text = resolve(ContractSheet::class)->for($this->file)->text();
    $html = (string) $this->get($this->url)->assertOk()->assertViewIs('onboarding.contract-print')->getContent();

    $expected = [$text['title'], $text['intro']];
    foreach ($text['fractions'] as $fraction) {
        $expected = [...$expected, "{$fraction['number']}.", "{$fraction['title']}.", $fraction['body']];
    }

    expect($html)->toContain(e("Vales de despensa del 10 % del salario.\nFondo de ahorro del 5 %."));
    $this->get($this->url)->assertSeeInOrder([...$expected, $text['closing'], 'Por Aceros del Norte, S.A. de C.V.', 'Gerardo Treviño Flores', 'La persona trabajadora'])
        ->assertDontSee('Representante de la empresa')
        ->assertDontSee('style="', false);
});

it('names who signs, never who printed it, and records the printing with its folio', function (): void {
    $this->owner->update(['name' => 'Quien Imprime']);
    Log::spy();

    $response = $this->get($this->url)->assertOk()->assertDontSee('Quien Imprime');

    $entry = AuditEntry::query()->where('event', 'onboarding.contract_printed')->sole();
    expect($entry->actor_id)->toBe($this->owner->id)->and($entry->subject_id)->toBe($this->file->id)->and($entry->metadata)->toBe([]);
    $response->assertSee('ING-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('onboarding.contract_printed', ['file_id' => $this->file->id])->once();
});

it('does not print while a fraction is missing', function (): void {
    EmploymentContract::query()->update(['pay_day' => null, 'pay_place' => null]);

    $this->get($this->url)->assertNotFound();
    expect(AuditEntry::query()->where('event', 'onboarding.contract_printed')->count())->toBe(0);
});

it('is forbidden to a viewer and not found for another company', function (): void {
    $this->actingAs(memberOf($this->a, TenantRole::Viewer))->get($this->url)->assertForbidden();
    $b = Tenant::factory()->create(['slug' => 'bravo']);
    $this->actingAs(memberOf($b, TenantRole::Owner));
    workIn($b);
    $this->get(route('tenant.onboarding.contract.print', [$b, $this->file->id]))->assertNotFound();
    workIn($this->a);
    expect(AuditEntry::query()->where('event', 'onboarding.contract_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document', function (): void {
    $this->get(route('tenant.onboarding.contract.show', [$this->a, $this->file->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url)->etc());
});
