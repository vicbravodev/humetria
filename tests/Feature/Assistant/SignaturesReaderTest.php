<?php

declare(strict_types=1);

use App\Modules\Assistant\Support\Readers\SignaturesReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Signatures\Contracts\SignatureRecords;
use App\Modules\Signatures\Data\SignatureCounts;
use App\Modules\Signatures\Support\EloquentSignatureRecords;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Database\Factories\Signatures\SignatureFactory;
use Spatie\Permission\Models\Role;
use Spatie\Permission\PermissionRegistrar;

mutates(SignaturesReader::class, EloquentSignatureRecords::class);

/*
 * Humi tells the actas by their counts (spec «Firma por documento» §12): signed by module and level, and what each module waits
 * to be signed. Never who signed, what, nor an acta's folio or code.
 */
beforeEach(function (): void {
    $this->a = Tenant::factory()->create();
    $this->scope = assistantScopeIn($this->a);
});

/** The line of Firmas as Humi tells it to `$test`'s scope. */
function signaturesLine(object $test): array
{
    return resolve(SignaturesReader::class)->status($test->scope)->toArray();
}

/** A center of `$tenant` where it was declared that nobody works standing, its certificate still unsigned: one signature Ley Silla waits for. */
function unsignedSeatingCertificate(Tenant $tenant): void
{
    SeatingProfile::factory()->create(['tenant_id' => $tenant->id, 'no_standing_positions' => true, 'sector' => null]);
}

it('reports signed counts by module and level and pending by module', function (): void {
    SignatureFactory::new()->count(2)->create(['tenant_id' => $this->a->id, 'kind' => 'disclosure.policy']);
    SignatureFactory::new()->badge()->createOne(['tenant_id' => $this->a->id, 'kind' => 'disclosure.policy']);
    SignatureFactory::new()->account()->createOne(['tenant_id' => $this->a->id, 'kind' => 'seating.assessment', 'stroke' => null]);
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'attendance.week', 'stroke' => null]);
    SignatureFactory::new()->badge()->createOne(['tenant_id' => $this->a->id, 'kind' => 'attendance.agreement']);
    unsignedSeatingCertificate($this->a);
    workIn($this->a);

    expect(resolve(SignatureRecords::class)->counts())->toEqual(new SignatureCounts(
        ['attendance' => ['strong' => 1, 'medium' => 1], 'disclosure' => ['strong' => 2, 'medium' => 1], 'seating' => ['strong' => 1, 'medium' => 0]],
        ['seating' => 1],
    ))->and(signaturesLine($this))->toMatchArray([
        'key' => 'signatures',
        'label' => 'Firmas',
        'state' => 'pending',
        'stateLabel' => 'Pendiente',
        'summary' => 'Firmados: Difusión, 2 con su llave y 1 en la tableta; Ley Silla, 1 con su llave; Asistencia, 1 con su llave y 1 en la tableta. Por firmar: Ley Silla, 1.',
        'link' => "/admin/{$this->a->slug}",
    ]);
});

it('never carries a name, a text or a folio', function (): void {
    $acta = SignatureFactory::new()->createOne([
        'tenant_id' => $this->a->id,
        'signer_name' => 'Zacarías Centinela',
        'title' => 'Título centinela',
        'text' => 'Texto centinela que nadie debe leer.',
        'reference' => '0c0c0c0c-1111-4222-8333-centinela000',
        'verification_code' => 'CODIGOCENTINELA',
        'stroke' => ['w' => 1000, 'h' => 400, 'strokes' => [[[777, 333], [778, 334]]]],
    ]);

    $line = json_encode(signaturesLine($this), JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE);

    expect($line)->toContain('Difusión, 1 con su llave')
        ->not->toContain('Zacarías')->not->toContain('Centinela')->not->toContain('centinela')
        ->not->toContain('CODIGOCENTINELA')->not->toContain('777')->not->toContain($acta->id)
        ->not->toContain(SignatureFolio::of($acta))->not->toContain('ACT-');
});

it('another company\'s actas are not counted', function (): void {
    $b = Tenant::factory()->create();
    SignatureFactory::new()->count(3)->create(['tenant_id' => $b->id, 'kind' => 'disclosure.policy']);
    SignatureFactory::new()->badge()->createOne(['tenant_id' => $b->id, 'kind' => 'leave.statement']);
    unsignedSeatingCertificate($b);
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'leave.statement']);
    workIn($this->a);

    expect(resolve(SignatureRecords::class)->counts())->toEqual(new SignatureCounts(['leave' => ['strong' => 1, 'medium' => 0]], []))
        ->and(signaturesLine($this))->toMatchArray([
            'state' => 'up_to_date',
            'stateLabel' => 'Al día',
            'summary' => 'Firmados: Vacaciones, 1 con su llave. Ningún documento espera firma.',
        ]);
});

it('says there is nothing signed nor to sign in a company without actas', function (): void {
    expect(signaturesLine($this))->toMatchArray([
        'state' => 'not_applicable',
        'stateLabel' => 'Sin firmas',
        'summary' => 'No hay documentos firmados ni por firmar en las áreas que ves.',
    ]);
});

it('tells nothing of a module the company does not have, signed or pending', function (): void {
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'seating.risks']);
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'disclosure.policy']);
    unsignedSeatingCertificate($this->a);
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['nom035'], CarbonImmutable::now(config()->string('app.display_timezone')));
    workIn($this->a);

    expect(signaturesLine($this)['summary'])->toBe('Firmados: Difusión, 1 con su llave. Ningún documento espera firma.');
});

it('tells each module only to whoever sees its area in the panel', function (): void {
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'seating.risks']);
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => 'onboarding.contract']);
    unsignedSeatingCertificate($this->a);
    Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole()->revokePermissionTo('view-seating');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->scope = assistantScopeIn($this->a);

    expect(signaturesLine($this)['summary'])->toBe('Firmados: Ingreso, 1 con su llave. Ningún documento espera firma.');
});

it('names every module that asks for signatures', function (string $kind, string $label): void {
    SignatureFactory::new()->createOne(['tenant_id' => $this->a->id, 'kind' => $kind]);

    expect(signaturesLine($this)['summary'])->toBe("Firmados: {$label}, 1 con su llave. Ningún documento espera firma.");
})->with([
    ['disclosure.policy', 'Difusión'],
    ['telework.document', 'Teletrabajo'],
    ['seating.risks', 'Ley Silla'],
    ['leave.statement', 'Vacaciones'],
    ['onboarding.contract', 'Ingreso'],
    ['attendance.agreement', 'Asistencia'],
]);

it('is pending while a module waits for a signature, before anything is signed', function (): void {
    unsignedSeatingCertificate($this->a);
    workIn($this->a);

    expect(signaturesLine($this))->toMatchArray(['state' => 'pending', 'summary' => 'Aún no hay documentos firmados. Por firmar: Ley Silla, 1.']);
});

/** The keys of the overview's lines for `$test`'s scope. */
function signaturesOverviewKeys(object $test): array
{
    return array_column(toolCard(GetComplianceOverview::class, $test->scope)['rows'], 'key');
}

it('tells the line in the overview, before roles and permissions, to a company with a module that asks for signatures', function (): void {
    expect(signaturesOverviewKeys($this))->toContain('signatures')
        ->and(array_slice(signaturesOverviewKeys($this), -2))->toBe(['signatures', 'access']);
});

it('does not tell the line to a company without any module that asks for signatures', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['pulse'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(signaturesOverviewKeys($this))->not->toContain('signatures');
});

it('does not tell the line to whoever sees none of the areas that ask for signatures', function (): void {
    Role::query()->whereNull('tenant_id')->where('name', 'hr')->sole()->revokePermissionTo('view-seating');
    resolve(PermissionRegistrar::class)->forgetCachedPermissions();
    $this->scope = assistantScopeIn($this->a);
    resolve(CompanyModules::class)->syncPlan($this->a->id, ['seating', 'pulse'], CarbonImmutable::now(config()->string('app.display_timezone')));

    expect(signaturesOverviewKeys($this))->not->toContain('signatures');
});

it('names the signatures to the model', function (): void {
    expect(mb_strtolower(resolve(GetComplianceOverview::class, ['scope' => $this->scope])->description()))->toContain('firmas');
});
