<?php

declare(strict_types=1);

use App\Modules\Disclosure\Actions\Acknowledge;
use App\Modules\Disclosure\Models\Acknowledgment;
use App\Modules\Disclosure\Models\Document;
use App\Modules\Disclosure\Models\DocumentCenter;
use App\Modules\Disclosure\Support\CompanyDisclosureStanding;
use App\Modules\Disclosure\Support\DeliveryStanding;
use App\Modules\Disclosure\Support\DisseminationPages;
use App\Modules\Disclosure\Support\PolicySignableSource;
use App\Modules\Disclosure\Support\PortalPolicyPages;
use App\Modules\Organization\Models\Employee;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\SoftAuthenticator;

mutates(PolicySignableSource::class, Acknowledge::class, PortalPolicyPages::class, DeliveryStanding::class, CompanyDisclosureStanding::class, DisseminationPages::class);

/*
 * The acknowledgment of the policy (criterio C-53) is signed (spec «Firma por documento» §7): the person reads it, draws the
 * signature and confirms with their key, or signs at the center's tablet with their badge and PIN. Without a key, the
 * confirmation without a signature of before. The acknowledgment keeps the acta's id; the dossiers count them by level.
 */
const POLICY_STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->travelTo('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme', 'legal_name' => 'Acme Manufacturas S.A. de C.V.']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana Ruiz']);
    workIn($this->tenant);
});

/** A published version of the policy that reached the plant, asked of `$person`; their request. */
function policyToSign(Employee $person, int $version = 1): Acknowledgment
{
    $policy = Document::query()->where('version', $version)->first() ?? Document::factory()->published()->policy()->create(['tenant_id' => test()->tenant->id, 'version' => $version, 'published_by' => test()->hr->id]);
    DocumentCenter::query()->firstOrCreate(['document_id' => $policy->id, 'work_center_id' => test()->plant->id], ['tenant_id' => test()->tenant->id]);

    return Acknowledgment::factory()->create(['tenant_id' => test()->tenant->id, 'document_id' => $policy->id, 'employee_id' => $person->id]);
}

/** A phone holding a key of `$person`, linked as WorkerAccess links it. */
function policyPhone(Employee $person): SoftAuthenticator
{
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($person->id, $phone->create($keys->registrationOptions($person->id, 'Persona')));
    WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    return $phone;
}

/** The addresses of signing the request `$ack` in the person's pages. */
function policySignUrls(Acknowledgment $ack): array
{
    $at = ['tenant' => 'acme', 'kind' => 'disclosure.policy', 'reference' => $ack->id];

    return ['show' => route('signatures.portal.show', $at), 'options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)];
}

/** `$person` signs `$ack` from their phone, with a stroke: begin, then the key's answer. */
function signPolicyFromPhone(Employee $person, Acknowledgment $ack, SoftAuthenticator $phone): Illuminate\Testing\TestResponse
{
    asPerson($person->id);
    $urls = policySignUrls($ack);
    $begun = test()->postJson($urls['options'], ['stroke' => POLICY_STROKE])->assertOk()->json();

    return test()->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $person->id)]);
}

/** `$person` signs their pending policy at the center's tablet, with the badge and the PIN, as the tablet does. */
function signPolicyAtTablet(Employee $person): string
{
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
    $source = resolve(PolicySignableSource::class);
    [$document] = $source->pendingFor(Signer::person($person->id));
    $result = resolve(DocumentSignatures::class)->signWithBadge($document, $badge->id, $person->id, Stroke::fromInput(POLICY_STROKE) ?? throw new LogicException, fn (string $id, $frozen): bool => $source->signed($frozen, Signer::person($person->id), $id));

    return $result->signatureId ?? throw new LogicException($result->status);
}

it('hands out the policy as a document to sign: its sections in full, on the tablet too, and the page to go back to', function (): void {
    $ack = policyToSign($this->ana);
    $document = resolve(PolicySignableSource::class)->find('disclosure.policy', $ack->id, Signer::person($this->ana->id));

    expect(resolve(PolicySignableSource::class)->kinds())->toBe(['disclosure.policy'])
        ->and(resolve(PolicySignableSource::class)->ability())->toBe('manage-disclosure')
        ->and($document?->kind)->toBe('disclosure.policy')
        ->and($document?->reference)->toBe($ack->id)
        ->and($document?->title)->toBe('Política de prevención de riesgos psicosociales, versión 1')
        ->and($document?->text)->toContain('Acme Manufacturas S.A. de C.V.')->not->toContain('{legal_name}')
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeTrue()
        ->and($document?->fileSha256)->toBeNull()
        ->and($document?->unsignedUrl)->toBe(route('portal.policy.show', 'acme'))
        ->and($document?->returnUrl)->toBe(route('portal.policy.show', 'acme'));

    $first = Document::query()->sole()->content[0];
    expect($document?->text)->toStartWith($first['heading']."\n".str_replace('{legal_name}', 'Acme Manufacturas S.A. de C.V.', $first['text']));
});

it('signing the policy records the acta and the acknowledgment with its id', function (): void {
    $ack = policyToSign($this->ana);
    $phone = policyPhone($this->ana);
    Log::spy();

    signPolicyFromPhone($this->ana, $ack, $phone)->assertOk()->assertJson(['redirect' => policySignUrls($ack)['show']]);

    $acta = Signature::query()->sole();
    $ack->refresh();
    expect($acta->kind)->toBe('disclosure.policy')
        ->and($acta->reference)->toBe($ack->id)
        ->and($acta->signer_employee_id)->toBe($this->ana->id)
        ->and($ack->signature_id)->toBe($acta->id)
        ->and($ack->channel)->toBe('portal')
        ->and($ack->acknowledged_at?->toIso8601String())->toBe('2026-11-20T18:00:00+00:00');
    Log::shouldHaveReceived('info')->with('disclosure.acknowledged', ['document_id' => $ack->document_id, 'employee_id' => $this->ana->id, 'channel' => 'portal', 'signature_id' => $acta->id])->once();

    // Signed, the policy is no longer asked of her: it leaves her list and her start.
    expect(resolve(PolicySignableSource::class)->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('a superseded version cannot be signed', function (): void {
    $ack = policyToSign($this->ana);
    $phone = policyPhone($this->ana);
    asPerson($this->ana->id);
    $urls = policySignUrls($ack);
    $begun = $this->postJson($urls['options'], ['stroke' => POLICY_STROKE])->assertOk()->json();

    // RH publishes another version while she draws: the one she read is no longer in force.
    policyToSign($this->ana, 2);

    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])
        ->assertStatus(409)->assertJson(['reason' => 'changed']);
    expect(Signature::query()->count())->toBe(0)
        ->and($ack->refresh()->acknowledged_at)->toBeNull()
        ->and($ack->signature_id)->toBeNull();
    $this->get($urls['show'])->assertNotFound();
});

it('keeps nothing when the policy was confirmed in between: the acta goes with the acknowledgment or not at all', function (): void {
    $ack = policyToSign($this->ana);
    $phone = policyPhone($this->ana);
    asPerson($this->ana->id);
    $urls = policySignUrls($ack);
    $begun = $this->postJson($urls['options'], ['stroke' => POLICY_STROKE])->assertOk()->json();
    // RH records it from the paper sheet meanwhile.
    $ack->update(['channel' => 'manual', 'acknowledged_at' => now(), 'recorded_by' => $this->hr->id]);

    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])->assertStatus(409);

    expect(Signature::query()->count())->toBe(0)->and($ack->refresh()->signature_id)->toBeNull();
});

it('the person signs the policy at the tablet', function (): void {
    $ack = policyToSign($this->ana);

    $id = signPolicyAtTablet($this->ana);

    expect(Signature::query()->sole()->method->value)->toBe('badge')
        ->and($ack->refresh()->signature_id)->toBe($id)
        ->and($ack->acknowledged_at)->not->toBeNull();
});

it('finds only a request of the person, pending, of the version in force at their center and of a company with NOM-035', function (): void {
    $source = resolve(PolicySignableSource::class);
    $ack = policyToSign($this->ana);
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $theirs = policyToSign($beto);
    $ana = Signer::person($this->ana->id);

    expect($source->find('disclosure.policy', $ack->id, $ana))->not->toBeNull()
        ->and($source->find('disclosure.policy', $theirs->id, $ana))->toBeNull()
        ->and($source->find('disclosure.policy', 'policy-1', $ana))->toBeNull()
        ->and($source->find('disclosure.policy', strtoupper($ack->id), $ana))->toBeNull()
        ->and($source->find('disclosure.other', $ack->id, $ana))->toBeNull()
        ->and($source->find('disclosure.policy', $ack->id, Signer::account($this->hr->id)))->toBeNull()
        ->and($source->find('disclosure.policy', $ack->id, $ana, ['choice' => 'yes']))->toBeNull()
        ->and($source->pendingFor(Signer::account($this->hr->id)))->toBe([]);

    // Moved to a center the policy did not reach: nothing in force to sign.
    $office = WorkCenter::factory()->for($this->tenant)->create();
    $this->ana->update(['work_center_id' => $office->id]);
    expect($source->find('disclosure.policy', $ack->id, $ana))->toBeNull()
        ->and($source->pendingFor($ana))->toBe([]);
    $this->ana->update(['work_center_id' => $this->plant->id]);

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['seating'], CarbonImmutable::now(config('app.display_timezone')));
    expect($source->find('disclosure.policy', $ack->id, $ana))->toBeNull()
        ->and($source->pendingFor($ana))->toBe([]);
});

it('finds nothing for a person who left the company: neither to sign nor waiting', function (): void {
    $source = resolve(PolicySignableSource::class);
    $ack = policyToSign($this->ana);
    $this->ana->update(['deactivated_at' => now()]);

    expect($source->find('disclosure.policy', $ack->id, Signer::person($this->ana->id)))->toBeNull()
        ->and($source->pendingFor(Signer::person($this->ana->id)))->toBe([]);
});

it('opens no request of another company, even with its id', function (): void {
    $globex = Tenant::factory()->create(['slug' => 'globex']);
    $center = WorkCenter::factory()->for($globex)->create();
    $beto = Employee::factory()->create(['tenant_id' => $globex->id, 'work_center_id' => $center->id]);
    $policy = Document::factory()->published()->policy()->create(['tenant_id' => $globex->id]);
    DocumentCenter::factory()->create(['tenant_id' => $globex->id, 'document_id' => $policy->id, 'work_center_id' => $center->id]);
    $theirs = Acknowledgment::factory()->create(['tenant_id' => $globex->id, 'document_id' => $policy->id, 'employee_id' => $beto->id]);
    policyPhone($this->ana);
    asPerson($this->ana->id);

    $this->get(policySignUrls($theirs)['show'])->assertNotFound();
    $this->postJson(policySignUrls($theirs)['options'], ['stroke' => POLICY_STROKE])->assertNotFound();
});

it('counts what the company waits for: the requests of the version in force not yet given by people still active there', function (): void {
    $source = resolve(PolicySignableSource::class);
    policyToSign($this->ana);
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    policyToSign($beto)->update(['channel' => 'portal', 'acknowledged_at' => now()]);
    $gone = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    policyToSign($gone);
    $gone->update(['deactivated_at' => now()]);

    expect($source->pendingCount())->toBe(1);

    // A new version asks again: the old request no longer counts, the new one does.
    policyToSign($this->ana, 2);
    expect($source->pendingCount())->toBe(1);
});

it('refuses the confirmation without a signature to a person with a key, and sends them to sign', function (): void {
    $ack = policyToSign($this->ana);
    policyPhone($this->ana);
    $slug = asPerson($this->ana->id);

    $this->post(route('portal.policy.acknowledge', $slug), ['document' => $ack->document_id])
        ->assertStatus(409)->assertHeader('X-Inertia-Location', route('portal.policy.show', $slug));

    expect($ack->refresh()->acknowledged_at)->toBeNull();
});

it('gives the policy page the way to sign to a person with a key, and only the confirmation without a signature to one without', function (): void {
    $ack = policyToSign($this->ana);
    $slug = asPerson($this->ana->id);

    $this->get(route('portal.policy.show', $slug))->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', false)
        ->where('signUrl', policySignUrls($ack)['show'])
        ->where('acknowledgment.actaUrl', null));

    policyPhone($this->ana);
    $this->get(route('portal.policy.show', $slug))->assertInertia(fn (Assert $page) => $page->where('hasKey', true)->where('signUrl', policySignUrls($ack)['show']));
});

it('shows the person their acta once signed, and nothing to sign', function (): void {
    $ack = policyToSign($this->ana);
    signPolicyFromPhone($this->ana, $ack, policyPhone($this->ana))->assertOk();
    $acta = Signature::query()->sole();

    $this->get(route('portal.policy.show', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('signUrl', null)
        ->where('acknowledgment.state', 'confirmed')
        ->where('acknowledgment.actaUrl', route('signatures.portal.print', ['acme', $acta->id])));
});

it('the dossier prints folio and level', function (): void {
    // One signs with her key, one at the tablet, one confirms without a key, one on paper, one waits.
    signPolicyFromPhone($this->ana, policyToSign($this->ana), policyPhone($this->ana))->assertOk();
    $people = Employee::factory()->count(4)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    $acks = $people->map(fn (Employee $person): Acknowledgment => policyToSign($person));
    signPolicyAtTablet($people[0]);
    resolve(Acknowledge::class)->handle($people[1]->id, $acks[1]->document_id);
    $acks[2]->update(['channel' => 'manual', 'acknowledged_at' => now(), 'recorded_by' => $this->hr->id]);

    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier.print', [$this->tenant, $this->plant->id]))->assertOk()
        ->assertSee('Acuses de lectura (no los pide la norma): 4 de 5 personas activas.')
        ->assertSee('Firmado con su llave: 1 · Firmado en la tableta: 1 · Confirmación sin firma: 1 · En papel: 1. Cada acta de firma se verifica con su folio y su código QR.')
        ->assertDontSee('Ana Ruiz');

    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier', [$this->tenant, $this->plant->id]))
        ->assertInertia(fn (Assert $page) => $page->where('levels', 'Firmado con su llave: 1 · Firmado en la tableta: 1 · Confirmación sin firma: 1 · En papel: 1. Cada acta de firma se verifica con su folio y su código QR.'));

    // The NOM-035 dossier reads them through the public contract of Disclosure.
    $this->actingAs($this->hr)->get(route('tenant.nom035.dossier.print', [$this->tenant, $this->plant->id]))->assertOk()
        ->assertSee('4 de 5 personas la leyeron (Firmado con su llave: 1 · Firmado en la tableta: 1 · Confirmación sin firma: 1 · En papel: 1). Cada acta de firma se verifica con su folio y su código QR.');

    // In the follow-up, each acta by its level and folio, never its text nor its stroke.
    $acta = Signature::query()->where('signer_employee_id', $this->ana->id)->sole();
    $response = $this->actingAs($this->hr)->get(route('tenant.disclosure.dissemination', $this->tenant));
    $response->assertInertia(fn (Assert $page) => $page->where('people.data', fn ($rows) => collect($rows)->contains(fn ($row): bool => $row['name'] === 'Ana Ruiz' && $row['channelLabel'] === 'Firmado con su llave · folio '.SignatureFolio::of($acta))));
    expect((string) $response->getContent())->not->toContain('strokes')->not->toContain($acta->text)->not->toContain($acta->verification_code);
});

it('an unsigned confirmation prints «Confirmación sin firma» and no word on actas, there being none', function (): void {
    $ack = policyToSign($this->ana);
    resolve(Acknowledge::class)->handle($this->ana->id, $ack->document_id);
    $paper = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
    policyToSign($paper)->update(['channel' => 'manual', 'acknowledged_at' => now(), 'recorded_by' => $this->hr->id]);

    expect($ack->refresh()->signature_id)->toBeNull();
    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier.print', [$this->tenant, $this->plant->id]))->assertOk()
        ->assertSee('Confirmación sin firma: 1 · En papel: 1.')
        ->assertDontSee('Cada acta de firma se verifica');
    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier', [$this->tenant, $this->plant->id]))
        ->assertInertia(fn (Assert $page) => $page->where('levels', 'Confirmación sin firma: 1 · En papel: 1.'));
    $this->actingAs($this->hr)->get(route('tenant.nom035.dossier.print', [$this->tenant, $this->plant->id]))->assertOk()
        ->assertSee('2 de 2 personas la leyeron (Confirmación sin firma: 1 · En papel: 1)')
        ->assertDontSee('Cada acta de firma se verifica');
});

it('prints no count by level while nobody confirmed', function (): void {
    policyToSign($this->ana);

    $this->actingAs($this->hr)->get(route('tenant.disclosure.dossier.print', [$this->tenant, $this->plant->id]))->assertOk()
        ->assertSee('Acuses de lectura (no los pide la norma): 0 de 1 persona activa.')
        ->assertDontSee('Cada acta de firma se verifica');
});

it('prints the acta of a policy to RH and the owner, for any center, as the module\'s pages show every center to them', function (): void {
    $south = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $south->id]);
    $ack = policyToSign($beto);
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'kind' => 'disclosure.policy', 'reference' => $ack->id, 'signer_employee_id' => $beto->id]);
    $stray = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'kind' => 'disclosure.policy', 'reference' => '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b']);

    foreach ([$this->hr, ownerOf($this->tenant)] as $account) {
        $this->actingAs($account)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk()->assertSee('Acta de firma');
        $this->actingAs($account)->get(route('tenant.signatures.print', ['acme', $stray->id]))->assertNotFound();
    }
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertForbidden();
    expect(resolve(PolicySignableSource::class)->mayPrint('telework.certificate', $ack->id, $this->hr->id))->toBeFalse()
        ->and(resolve(PolicySignableSource::class)->mayPrint('disclosure.policy', strtoupper($ack->id), $this->hr->id))->toBeFalse();
});

it('keeps no acta for someone the request is not of, nor once the policy was acknowledged in between', function (): void {
    $source = resolve(PolicySignableSource::class);
    $ack = policyToSign($this->ana);
    $document = $source->find('disclosure.policy', $ack->id, Signer::person($this->ana->id));
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);

    expect($document)->not->toBeNull()
        ->and($source->signed($document, Signer::person($beto->id), '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'))->toBeFalse();

    resolve(Acknowledge::class)->handle($this->ana->id, $ack->document_id);

    expect($source->signed($document, Signer::person($this->ana->id), '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'))->toBeFalse()
        ->and($ack->refresh()->signature_id)->toBeNull();
});

it('counts nothing the company waits for while it does not have the module', function (): void {
    policyToSign($this->ana);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['seating'], CarbonImmutable::now(config('app.display_timezone')));

    expect(resolve(PolicySignableSource::class)->pendingCount())->toBe(0);
});
