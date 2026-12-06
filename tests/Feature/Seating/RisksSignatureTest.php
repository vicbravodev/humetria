<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Actions\AcknowledgeRisks;
use App\Modules\Seating\Enums\MeasureKind;
use App\Modules\Seating\Http\Controllers\PortalAcknowledgmentController;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\Dossier;
use App\Modules\Seating\Support\PortalAssessment;
use App\Modules\Seating\Support\RisksSignableSource;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;
use Tests\Support\SoftAuthenticator;

mutates(RisksSignableSource::class, AcknowledgeRisks::class, PortalAcknowledgmentController::class, PortalAssessment::class, Dossier::class);

/*
 * The acknowledgment of the risks (criterio C-11, Quinta H) is signed (spec «Firma por documento» §7): the person reads the
 * result of their assessment and its measures, draws the signature and confirms with their key, or signs at the center's
 * tablet with their badge and PIN. Without a key, the confirmation without a signature of before. Only a new signed
 * assessment asks again.
 */
beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->position = StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz']);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'position_id' => $this->position->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
});

/** A signed assessment of `$person`, signed `$daysAgo` days ago. */
function risksAssessed(Employee $person, int $daysAgo = 2): RiskAssessment
{
    return RiskAssessment::factory()->signed()->create(['tenant_id' => test()->tenant->id, 'employee_id' => $person->id, 'position_id' => test()->position->id, 'work_center_id' => test()->center->id, 'signed_at' => now()->subDays($daysAgo)]);
}

/** A phone holding a key of `$person`, linked as WorkerAccess links it. */
function risksPhone(Employee $person): SoftAuthenticator
{
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($person->id, $phone->create($keys->registrationOptions($person->id, 'Persona')));
    WorkerCredential::factory()->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    return $phone;
}

/** The addresses of signing the risks of `$assessment` in the person's pages. */
function risksSignUrls(RiskAssessment $assessment): array
{
    $at = ['tenant' => 'acme', 'kind' => 'seating.risks', 'reference' => $assessment->id];

    return ['show' => route('signatures.portal.show', $at), 'options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)];
}

/** `$person` signs the risks of `$assessment` from their phone, with a stroke: begin, then the key's answer. */
function signRisksFromPhone(Employee $person, RiskAssessment $assessment, SoftAuthenticator $phone): TestResponse
{
    asPerson($person->id);
    $urls = risksSignUrls($assessment);
    $begun = test()->postJson($urls['options'], ['stroke' => PanelSigning::STROKE])->assertOk()->json();

    return test()->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $person->id)]);
}

/** `$person` signs their pending risks at the center's tablet, with the badge and the PIN, as the tablet does. */
function signRisksAtTablet(Employee $person): string
{
    $badge = WorkerBadge::factory()->withCode('K7M2Q9XR4T8P')->withPin('482913')->create(['tenant_id' => $person->tenant_id, 'employee_id' => $person->id]);
    $source = resolve(RisksSignableSource::class);
    [$document] = $source->pendingFor(Signer::person($person->id));
    $result = resolve(DocumentSignatures::class)->signWithBadge($document, $badge->id, $person->id, Stroke::fromInput(PanelSigning::STROKE) ?? throw new LogicException, fn (string $id, $frozen): bool => $source->signed($frozen, Signer::person($person->id), $id));

    return $result->signatureId ?? throw new LogicException($result->status);
}

it('hands out the result of the current assessment as a document to sign: level, measures, on the tablet too', function (): void {
    $assessment = risksAssessed($this->ana);
    PreventiveMeasure::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'assessment_id' => $assessment->id, 'position_id' => $this->position->id, 'kind' => MeasureKind::ActiveBreaks]);

    $document = resolve(RisksSignableSource::class)->find('seating.risks', $assessment->id, Signer::person($this->ana->id));

    expect(resolve(RisksSignableSource::class)->kinds())->toBe(['seating.risks'])
        ->and(resolve(RisksSignableSource::class)->ability())->toBe('assess-seating')
        ->and($document?->reference)->toBe($assessment->id)
        ->and($document?->title)->toBe('Acuse de riesgos de trabajo de pie (Ley Silla)')
        ->and($document?->text)->toBe("Resultado de su evaluación\nLa Comisión de Seguridad e Higiene evaluó su trabajo de pie el 27/02/2026.\n\nSu nivel de riesgo: Bajo\n\nMedidas para cuidarle\n- ".MeasureKind::ActiveBreaks->label()."\n\nFirmo que me informaron de los riesgos de trabajar de pie y de las medidas de este resultado (Disposiciones de Ley Silla, Quinta H).")
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeTrue()
        ->and($document?->unsignedUrl)->toBe(route('portal.seating.acknowledgment', 'acme'))
        ->and($document?->returnUrl)->toBe(route('portal.seating.acknowledgment', 'acme'));
});

it('the person signs the risks with their key, and the acknowledgment keeps the acta id', function (): void {
    $assessment = risksAssessed($this->ana);
    $phone = risksPhone($this->ana);
    Log::spy();

    signRisksFromPhone($this->ana, $assessment, $phone)->assertOk()->assertJson(['redirect' => risksSignUrls($assessment)['show']]);

    $acta = Signature::query()->sole();
    $ack = RiskAcknowledgment::query()->sole();
    expect($acta->kind)->toBe('seating.risks')
        ->and($acta->signer_employee_id)->toBe($this->ana->id)
        ->and($ack->assessment_id)->toBe($assessment->id)
        ->and($ack->signature_id)->toBe($acta->id)
        ->and($ack->acknowledged_at->toDateTimeString())->toBe('2026-03-01 12:00:00');
    Log::shouldHaveReceived('info')->with('seating.acknowledged', ['assessment_id' => $assessment->id, 'work_center_id' => $this->center->id, 'signature_id' => $acta->id])->once();

    $this->get(route('portal.seating.acknowledgment', 'acme'))->assertInertia(fn (Assert $page) => $page
        ->where('acknowledgment', null)->where('signUrl', null)->where('acknowledgedOn', '2026-03-01')
        ->where('actaUrl', route('signatures.portal.print', ['acme', $acta->id])));
});

it('the person signs the risks at the tablet', function (): void {
    $assessment = risksAssessed($this->ana);

    $id = signRisksAtTablet($this->ana);

    expect(Signature::query()->sole()->method->value)->toBe('badge')
        ->and(RiskAcknowledgment::query()->sole()->signature_id)->toBe($id)
        ->and(RiskAcknowledgment::query()->sole()->assessment_id)->toBe($assessment->id);
});

it('a person whose profile became incomplete after their assessment is asked to sign, is counted, and signs', function (): void {
    $assessment = risksAssessed($this->ana);
    $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);
    $source = resolve(RisksSignableSource::class);

    expect($source->pendingFor(Signer::person($this->ana->id)))->toHaveCount(1)
        ->and($source->pendingCount())->toBe(1);

    signRisksFromPhone($this->ana, $assessment, risksPhone($this->ana))->assertOk();

    expect(RiskAcknowledgment::query()->sole()->signature_id)->toBe(Signature::query()->sole()->id);
});

it('changing measures does not ask the risks again, and a new signed assessment does', function (): void {
    $first = risksAssessed($this->ana, 10);
    signRisksAtTablet($this->ana);
    PreventiveMeasure::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'assessment_id' => $first->id, 'position_id' => $this->position->id, 'kind' => MeasureKind::CushionedFloor]);
    $source = resolve(RisksSignableSource::class);

    expect($source->pendingFor(Signer::person($this->ana->id)))->toBe([])
        ->and($source->find('seating.risks', $first->id, Signer::person($this->ana->id)))->toBeNull()
        ->and(RiskAcknowledgment::query()->sole()->signature_id)->not->toBeNull();

    $second = risksAssessed($this->ana, 1);

    expect(array_map(fn ($document) => $document->reference, $source->pendingFor(Signer::person($this->ana->id))))->toBe([$second->id])
        ->and($source->find('seating.risks', $first->id, Signer::person($this->ana->id)))->toBeNull();
});

it('keeps nothing when the person confirmed in between: the acta goes with the acknowledgment or not at all', function (): void {
    $assessment = risksAssessed($this->ana);
    $phone = risksPhone($this->ana);
    asPerson($this->ana->id);
    $urls = risksSignUrls($assessment);
    $begun = $this->postJson($urls['options'], ['stroke' => PanelSigning::STROKE])->assertOk()->json();
    resolve(AcknowledgeRisks::class)->handle($this->ana->id);

    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])->assertStatus(409);

    expect(Signature::query()->count())->toBe(0)->and(RiskAcknowledgment::query()->sole()->signature_id)->toBeNull();
});

it('finds only the current assessment of the person, not acknowledged, of an active person in a company with Ley Silla', function (string $case): void {
    $assessment = risksAssessed($this->ana);
    $signer = Signer::person($this->ana->id);
    $reference = $assessment->id;
    $answer = [];
    match ($case) {
        'an account' => $signer = Signer::account($this->hr->id),
        'an answer' => $answer = ['agree' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'another person' => $signer = Signer::person(Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id])->id),
        'an older assessment' => risksAssessed($this->ana, 1),
        'acknowledged' => resolve(AcknowledgeRisks::class)->handle($this->ana->id),
        'left the company' => $this->ana->update(['deactivated_at' => now()]),
        'Ley Silla stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = RiskAssessment::factory()->signed()->create()->id,
    };

    expect(resolve(RisksSignableSource::class)->find('seating.risks', $reference, $signer, $answer))->toBeNull();
})->with(['an account', 'an answer', 'an uppercase reference', 'another person', 'an older assessment', 'acknowledged', 'left the company', 'Ley Silla stopped', 'another company']);

it('opens no assessment of another company to sign, even with its id', function (): void {
    risksAssessed($this->ana);
    $other = Tenant::factory()->create();
    $foreign = RiskAssessment::factory()->signed()->create(['tenant_id' => $other->id]);
    risksPhone($this->ana);
    asPerson($this->ana->id);

    $this->get(risksSignUrls($foreign)['show'])->assertNotFound();
});

it('counts what the company waits for: current assessments not acknowledged, of people still active', function (): void {
    risksAssessed($this->ana);
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    risksAssessed($beto, 5);
    risksAssessed($beto, 1);
    $gone = Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    risksAssessed($gone);
    $done = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    risksAssessed($done);
    resolve(AcknowledgeRisks::class)->handle($done->id);

    expect(resolve(RisksSignableSource::class)->pendingCount())->toBe(2);

    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    expect(resolve(RisksSignableSource::class)->pendingCount())->toBe(0);
});

it('refuses the confirmation without a signature to a person with a key, and sends them to sign', function (): void {
    risksAssessed($this->ana);
    risksPhone($this->ana);
    $slug = asPerson($this->ana->id);

    $this->post(route('portal.seating.acknowledgments.store', $slug))->assertStatus(409)->assertHeader('X-Inertia-Location', route('portal.seating.acknowledgment', $slug));

    expect(RiskAcknowledgment::query()->count())->toBe(0);
});

it('gives the result page the way to sign, with or without a key', function (): void {
    $assessment = risksAssessed($this->ana);
    $slug = asPerson($this->ana->id);

    $this->get(route('portal.seating.acknowledgment', $slug))->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', false)->where('signUrl', risksSignUrls($assessment)['show'])->where('actaUrl', null));

    risksPhone($this->ana);
    $this->get(route('portal.seating.acknowledgment', $slug))->assertInertia(fn (Assert $page) => $page->where('hasKey', true));
});

it('a confirmation without a signature has no acta', function (): void {
    risksAssessed($this->ana);
    $slug = asPerson($this->ana->id);

    $this->post(route('portal.seating.acknowledgments.store', $slug))->assertRedirect(route('portal.seating.acknowledgment', $slug));

    expect(RiskAcknowledgment::query()->sole()->signature_id)->toBeNull();
    $this->get(route('portal.seating.acknowledgment', $slug))->assertInertia(fn (Assert $page) => $page->where('actaUrl', null)->where('acknowledgedOn', '2026-03-01'));
});

it('the dossier counts the assessments and the acknowledgments by level, and says how an acta is verified only when there is one', function (): void {
    $cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $cora->id]);
    $people = Employee::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    foreach ($people as $person) {
        PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $person->id, 'position_id' => $this->position->id]);
    }
    // Ana's assessment comes from before the actas, and she confirms without a key; the other two sign theirs.
    risksAssessed($this->ana);
    resolve(AcknowledgeRisks::class)->handle($this->ana->id);
    $url = route('tenant.seating.dossier', [$this->tenant, $this->center->id]);
    $print = route('tenant.seating.dossier.print', [$this->tenant, $this->center->id]);

    $this->actingAs($this->hr)->get($url)->assertInertia(fn (Assert $page) => $page->where('signatures', 'Evaluaciones vigentes: Firmada sin acta: 1. Acuses de riesgos: Confirmación sin firma: 1.'));
    $this->get($print)->assertOk()->assertSee('Acuses de riesgos: Confirmación sin firma: 1.')->assertDontSee('Cada acta de firma se verifica');

    $draft = RiskAssessment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $people[0]->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id,
        'scores' => array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'discomfort', 'pauses'], 1), 'other_aspects' => 'Ninguno.', 'verified_on' => '2026-02-27']);
    PanelSigning::sign($cora, 'acme', 'seating.assessment', $draft->id)->assertOk();
    signRisksAtTablet($people[0]);
    risksAssessed($people[1]);
    signRisksFromPhone($people[1], RiskAssessment::query()->where('employee_id', $people[1]->id)->sole(), risksPhone($people[1]))->assertOk();

    $lines = [
        'Evaluaciones vigentes: Firmado con su llave: 1 · Firmada sin acta: 2.',
        'Acuses de riesgos: Firmado con su llave: 1 · Firmado en la tableta: 1 · Confirmación sin firma: 1.',
        'Cada acta de firma se verifica con su folio y su código QR.',
    ];
    $this->actingAs($this->hr)->get($url)->assertInertia(fn (Assert $page) => $page->where('signatures', implode(' ', $lines)));
    $response = $this->get($print)->assertOk()->assertSee($lines[0])->assertSee($lines[1])->assertSee($lines[2])->assertDontSee('Ana Ruiz');
    expect((string) $response->getContent())->not->toContain('strokes')->not->toContain('Su nivel de riesgo');
});

/*
 * The result opens behind a recent proof in the person's Ley Silla page (portal.seating.acknowledgment): its signing page and
 * its acta in the person's pages do too (ruling R39). Signing still takes no proof: the key is the proof.
 */
it('opens the risks to sign only behind a recent proof, and the person with a key lands back on them', function (): void {
    $assessment = risksAssessed($this->ana);
    $phone = risksPhone($this->ana);
    $this->withCredentials()->withCookie(config()->string('session.cookie'), Illuminate\Support\Str::random(40));
    enteredAs($this->ana->id, App\Modules\WorkerAccess\Enums\EntryVia::RequestedLink);
    $show = risksSignUrls($assessment)['show'];

    $this->get($show)->assertRedirect(route('worker.proof.show', 'acme'));

    $options = $this->postJson(route('worker.proof.options', 'acme'))->assertOk()->json();
    $this->postJson(route('worker.proof.store', 'acme'), ['credential' => $phone->get($options, $this->ana->id)])->assertOk()->assertJson(['redirect' => $show]);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->component('signatures/portal-sign')->where('document.title', 'Acuse de riesgos de trabajo de pie (Ley Silla)'));
});

it('opens the risks to sign behind a proof by code for a person without a key, and lands back on them', function (): void {
    Illuminate\Support\Facades\Notification::fake();
    $this->ana->forceFill(['email' => 'ana@acme.mx'])->save();
    $assessment = risksAssessed($this->ana);
    $this->withCredentials()->withCookie(config()->string('session.cookie'), Illuminate\Support\Str::random(40));
    enteredAs($this->ana->id, App\Modules\WorkerAccess\Enums\EntryVia::RequestedLink);
    $show = risksSignUrls($assessment)['show'];

    $this->get($show)->assertRedirect(route('worker.proof.show', 'acme'));

    $this->postJson(route('worker.proof.code.send', 'acme'))->assertOk();
    $code = null;
    Illuminate\Support\Facades\Notification::assertSentOnDemand(App\Modules\WorkerAccess\Notifications\ProofCode::class, function (App\Modules\WorkerAccess\Notifications\ProofCode $notice) use (&$code): bool {
        $code = $notice->code;

        return true;
    });
    $this->postJson(route('worker.proof.code.check', 'acme'), ['code' => $code])->assertOk()->assertJson(['redirect' => $show]);
    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->where('hasKey', false)->where('unsignedUrl', route('portal.seating.acknowledgment', 'acme')));
});

it('prints the acta of the risks to the person only behind a recent proof, and shows it signed right after signing without one', function (): void {
    $assessment = risksAssessed($this->ana);
    $phone = risksPhone($this->ana);
    $show = risksSignUrls($assessment)['show'];
    // Entering with the key is a proof; signing takes none, and the page the signature lands on outlives the proof.
    signRisksFromPhone($this->ana, $assessment, $phone)->assertOk()->assertJson(['redirect' => $show]);
    $this->travel(6)->minutes();
    $acta = Signature::query()->sole();

    $this->get($show)->assertOk()->assertInertia(fn (Assert $page) => $page->where('document', null)->where('signed.folio', App\Modules\Signatures\Support\SignatureFolio::of($acta)));
    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertRedirect(route('worker.proof.show', 'acme'));
    $this->get($show)->assertRedirect(route('worker.proof.show', 'acme'));
});

it('keeps no acta for an account, nor for a person with no signed assessment', function (): void {
    $assessment = risksAssessed($this->ana);
    $document = resolve(RisksSignableSource::class)->find('seating.risks', $assessment->id, Signer::person($this->ana->id));
    $beto = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);

    expect($document)->not->toBeNull()
        ->and(resolve(RisksSignableSource::class)->signed($document, Signer::account($this->hr->id), '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'))->toBeFalse()
        ->and(resolve(RisksSignableSource::class)->signed($document, Signer::person($beto->id), '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'))->toBeFalse()
        ->and(RiskAcknowledgment::query()->count())->toBe(0);
});
