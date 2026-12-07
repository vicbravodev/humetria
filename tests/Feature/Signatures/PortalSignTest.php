<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\ReadBehindProof;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Encryption\Encrypter;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;

mutates(SignPages::class, ActaPrint::class);

/** The three addresses of signing `$reference` in the person's pages: the document goes in the query, never in the path. */
function portalSign(string $slug, string $reference = 'policy-1'): array
{
    $at = ['tenant' => $slug, 'kind' => FakeSignableSource::KIND, 'reference' => $reference];

    return ['show' => route('signatures.portal.show', $at), 'options' => route('signatures.portal.options', $at), 'store' => route('signatures.portal.store', $at)];
}

/** A phone with a key linked to the person, as WorkerAccess links it. */
function portalPhone(string $tenantId, string $employeeId): SoftAuthenticator
{
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($employeeId, $phone->create($keys->registrationOptions($employeeId, 'Persona')));
    WorkerCredential::factory()->create(['tenant_id' => $tenantId, 'employee_id' => $employeeId, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    return $phone;
}

const PORTAL_STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $this->bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Bruno Díaz']);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
});

it('shows the document and the pad to a person with a key', function (): void {
    portalPhone($this->tenant->id, $this->ana->id);
    $this->source->unsignedUrl = '/me/acme/policy';
    $urls = portalSign(asPerson($this->ana->id));

    expect($urls['show'])->toBe('http://localhost/me/acme/sign?kind=test.policy&reference=policy-1');
    $this->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('signatures/portal-sign')
        ->where('company', $this->tenant->trade_name)
        ->where('document.title', 'Política de prevención')
        ->where('document.text', $this->source->text)
        ->where('document.withStroke', true)
        ->where('signed', null)
        ->where('hasKey', true)
        ->where('unsignedUrl', null)
        ->where('returnUrl', '/me')
        ->where('urls.options', $urls['options'])
        ->where('urls.store', $urls['store']));
});

it('offers the unsigned confirmation only to a person without a key, with the way to create one', function (): void {
    $this->source->unsignedUrl = '/me/acme/policy';

    $this->get(portalSign(asPerson($this->ana->id))['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', false)
        ->where('unsignedUrl', '/me/acme/policy')
        ->where('keyUrl', route('worker.key.show', 'acme')));
});

it('never offers it when the document requires a signature', function (): void {
    $this->get(portalSign(asPerson($this->ana->id))['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('hasKey', false)
        ->where('unsignedUrl', null));
});

it('a document not asked of the person is a 404', function (): void {
    $this->source->askedOf = $this->bruno->id;

    $this->get(portalSign(asPerson($this->ana->id))['show'])->assertNotFound();
});

it('reads the document from the query as strictly as from a path: missing, a list or a stray value is a 404', function (array $query): void {
    $slug = asPerson($this->ana->id);

    $this->get(route('signatures.portal.show', $slug).'?'.http_build_query($query))->assertNotFound();
    $this->postJson(route('signatures.portal.options', $slug).'?'.http_build_query($query), ['stroke' => null])->assertNotFound();
})->with([
    'nothing' => [[]],
    'no reference' => [['kind' => FakeSignableSource::KIND]],
    'no kind' => [['reference' => 'policy-1']],
    'a kind as a list' => [['kind' => [FakeSignableSource::KIND], 'reference' => 'policy-1']],
    'a reference as a list' => [['kind' => FakeSignableSource::KIND, 'reference' => ['policy-1']]],
    'a kind without its module' => [['kind' => 'policy', 'reference' => 'policy-1']],
    'a reference with a slash' => [['kind' => FakeSignableSource::KIND, 'reference' => '../policy-1']],
    'a reference too long' => [['kind' => FakeSignableSource::KIND, 'reference' => str_repeat('a', 65)]],
    'a reference with a space inside' => [['kind' => FakeSignableSource::KIND, 'reference' => 'policy 1']],
    'a kind with a capital' => [['kind' => 'Test.policy', 'reference' => 'policy-1']],
    'a kind nobody hands out' => [['kind' => 'nobody.policy', 'reference' => 'policy-1']],
]);

it('signs end to end and redirects to the page, which shows the acta and the way back', function (): void {
    $phone = portalPhone($this->tenant->id, $this->ana->id);
    $slug = asPerson($this->ana->id);
    $urls = portalSign($slug);

    $begun = $this->postJson($urls['options'], ['stroke' => PORTAL_STROKE])->assertOk()->json();
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])
        ->assertOk()->assertJson(['redirect' => $urls['show']]);

    $acta = Signature::query()->sole();
    expect($acta->signer_employee_id)->toBe($this->ana->id)
        ->and($acta->stroke)->toEqual(PORTAL_STROKE)
        ->and($this->source->acknowledged)->toBe([['policy-1', $acta->id]]);

    $this->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('document', null)
        ->where('signed.method', 'Firmado con su llave')
        ->where('signed.folio', SignatureFolio::of($acta))
        ->where('signed.actaUrl', route('signatures.portal.print', [$slug, $acta->id]))
        ->where('signed.returnUrl', '/me'));
});

it('another company\'s reference is a 404 (its document and its acta), and its pages never open with this session', function (): void {
    $other = Tenant::factory()->create(['slug' => 'globex']);
    $beto = EmployeeFactory::new()->create(['tenant_id' => $other->id, 'name' => 'Beto Ruiz']);
    $theirs = Signature::factory()->create(['tenant_id' => $other->id, 'signer_employee_id' => $beto->id, 'signer_name' => 'Beto Ruiz', 'kind' => FakeSignableSource::KIND, 'reference' => 'globex-1']);
    portalPhone($this->tenant->id, $this->ana->id);
    $slug = asPerson($this->ana->id);

    // Company B's pages under company A's session open nothing of B: like every page of the person (RequireWorkerSession), the
    // page goes to B's entrance and a call answers 401; A's session never reaches B's document.
    $this->get(portalSign('globex', 'globex-1')['show'])->assertRedirect(route('worker.home', 'globex'));
    $this->postJson(portalSign('globex', 'globex-1')['options'], ['stroke' => PORTAL_STROKE])->assertUnauthorized();
    $this->postJson(portalSign('globex', 'globex-1')['store'], ['pending' => $theirs->id, 'credential' => ['id' => 'x']])->assertUnauthorized();
    // B's reference under A's address: the document is no longer asked of anyone, and B's acta is not A's to show.
    $this->source->askedOf = $beto->id;
    // A test keeps one app across requests: enter company A again, as a new request would.
    $slug = asPerson($this->ana->id);
    $this->get(portalSign($slug, 'globex-1')['show'])->assertNotFound();
    $this->postJson(portalSign($slug, 'globex-1')['options'], ['stroke' => PORTAL_STROKE])->assertNotFound();
    // B's acta, printed from A's pages.
    $this->get(route('signatures.portal.print', [$slug, $theirs->id]))->assertNotFound();

    expect(Signature::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('refuses an invalid stroke with 422', function (): void {
    portalPhone($this->tenant->id, $this->ana->id);

    $this->postJson(portalSign(asPerson($this->ana->id))['options'], ['stroke' => ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0]]]]])
        ->assertUnprocessable()->assertJsonValidationErrors('stroke');
});

it('tells a stroke on a document signed without one, and only that, as the stroke\'s error', function (): void {
    portalPhone($this->tenant->id, $this->ana->id);
    $this->source->withStroke = false;

    $this->postJson(portalSign(asPerson($this->ana->id))['options'], ['stroke' => PORTAL_STROKE])
        ->assertUnprocessable()->assertJsonValidationErrors(['stroke' => 'Este documento se firma sin trazo.']);
});

it('never turns a failure of another kind into the stroke\'s error', function (): void {
    portalPhone($this->tenant->id, $this->ana->id);
    $slug = asPerson($this->ana->id);
    $this->mock(DocumentSignatures::class)->shouldReceive('beginWithWorkerKey')->andThrow(new InvalidArgumentException('Another failure.'));
    $this->withoutExceptionHandling();

    expect(fn () => $this->postJson(portalSign($slug)['options'], ['stroke' => PORTAL_STROKE]))->toThrow(InvalidArgumentException::class, 'Another failure.');
});

it('completes only the signature the person began for this document', function (): void {
    $phone = portalPhone($this->tenant->id, $this->ana->id);
    $slug = asPerson($this->ana->id);

    $begun = $this->postJson(portalSign($slug, 'policy-2')['options'], ['stroke' => PORTAL_STROKE])->json();
    $this->postJson(portalSign($slug)['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $this->ana->id)])->assertNotFound();

    expect(Signature::query()->count())->toBe(0);
});

it('the page props carry no other person\'s data', function (): void {
    Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->bruno->id, 'signer_name' => 'Bruno Díaz', 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1']);

    $props = json_encode($this->get(portalSign(asPerson($this->ana->id))['show'])->assertOk()->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->not->toContain('Bruno')->and($props)->not->toContain($this->bruno->id)->and($props)->toContain('"signed":null');
});

it('prints only the person\'s own acta', function (): void {
    $own = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'signer_name' => 'Ana López', 'text' => 'Recibí la política 7.']);
    $theirs = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->bruno->id, 'signer_name' => 'Bruno Díaz']);
    $slug = asPerson($this->ana->id);

    $this->get(route('signatures.portal.print', [$slug, $own->id]))->assertOk()
        ->assertSee('Acta de firma')
        ->assertSee('Recibí la política 7.')
        ->assertSee('Ana López')
        ->assertSee(SignatureFolio::of($own))
        ->assertSee($own->manifest_sha256)
        ->assertSee('<svg', false);
    $this->get(route('signatures.portal.print', [$slug, $theirs->id]))->assertNotFound();
    $this->get(route('signatures.portal.print', [$slug, '0b8a3f43-5c1e-4b8d-9a65-2f1d3c4b5a69']))->assertNotFound();

    expect(AuditEntry::query()->where('event', 'signatures.printed')->sole()->subject_id)->toBe($own->id);
});

it('prints an acta signed without a stroke, and says when its text cannot be read', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'stroke' => null, 'text' => 'Recibí la política 7.']);
    $slug = asPerson($this->ana->id);
    Signature::encryptUsing(new Encrypter(random_bytes(32), 'aes-256-cbc'));

    try {
        $this->get(route('signatures.portal.print', [$slug, $acta->id]))->assertOk()
            ->assertSee('Sin trazo: firmó solo con su llave')
            ->assertSee('El texto de este documento no está disponible')
            ->assertDontSee('Recibí la política 7.');
    } finally {
        Signature::encryptUsing(null);
    }
});

it('a visitor without the person\'s session goes to enter', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id]);

    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertRedirect();
});

it('opens and prints a document whose module page takes no proof without one, as that page does', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'kind' => FakeSignableSource::KIND, 'text' => 'Recibí la política 7.']);
    enteredAs($this->ana->id, App\Modules\WorkerAccess\Enums\EntryVia::RequestedLink);

    $this->get(portalSign('acme', 'policy-2')['show'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('document.title', 'Política de prevención'));
    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertOk()->assertSee('Recibí la política 7.');
});

it('prints the title of the document once, and keeps the stroke, its data and the QR together on one sheet', function (): void {
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'signer_employee_id' => $this->ana->id, 'kind' => 'disclosure.policy', 'title' => 'Política de prevención 2026']);
    $html = (string) $this->get(route('signatures.portal.print', [asPerson($this->ana->id), $acta->id]))->assertOk()->getContent();
    $page = (string) preg_replace('/<style\b.*?<\/style>/s', '', $html);

    expect(substr_count($page, 'Política de prevención 2026'))->toBe(1)
        ->and($page)->toContain('<h2>Política de prevención 2026</h2>')
        ->and($page)->toContain('Acuse de política')
        ->and($page)->toMatch('/<section class="acta-proof">\s*<div class="acta-stroke">.*<dl class="facts">.*<div class="acta-verify">.*<\/section>/s')
        ->and($html)->toContain('.acta-proof { break-inside: avoid;');
});

it('keeps the last five signatures the person began, forgetting the oldest first', function (): void {
    $phone = portalPhone($this->tenant->id, $this->ana->id);
    $urls = portalSign(asPerson($this->ana->id));
    $begun = array_map(fn (): mixed => $this->postJson($urls['options'], ['stroke' => PORTAL_STROKE])->assertOk()->json(), range(1, 6));

    $this->postJson($urls['store'], ['pending' => $begun[0]['pending'], 'credential' => $phone->get($begun[0]['options'], $this->ana->id)])->assertNotFound();
    $this->postJson($urls['store'], ['pending' => $begun[1]['pending'], 'credential' => $phone->get($begun[1]['options'], $this->ana->id)])->assertOk();
});

/** The fake module with its own page in the person's pages behind a recent proof, as Ley Silla's and «Mi ingreso» are. */
function behindProofSource(FakeSignableSource $fake): SignableSource
{
    return new class($fake) implements ReadBehindProof, SignableSource
    {
        public function __construct(private readonly FakeSignableSource $fake) {}

        public function kinds(): array
        {
            return $this->fake->kinds();
        }

        public function find(string $kind, string $reference, Signer $signer, array $answer = []): ?SignableDocument
        {
            return $this->fake->find($kind, $reference, $signer, $answer);
        }

        public function signed(SignableDocument $document, Signer $signer, string $signatureId): bool
        {
            return $this->fake->signed($document, $signer, $signatureId);
        }

        public function pendingFor(Signer $signer): array
        {
            return $this->fake->pendingFor($signer);
        }

        public function pendingCount(): int
        {
            return $this->fake->pendingCount();
        }

        public function ability(): string
        {
            return $this->fake->ability();
        }

        public function mayPrint(string $kind, string $reference, int $userId): bool
        {
            return $this->fake->mayPrint($kind, $reference, $userId);
        }
    };
}

/** Ana signs `policy-1` with her key and her proof expires: the URLs of that document. */
function signedBehindProof(object $test): array
{
    app()->instance(FakeSignableSource::class, behindProofSource($test->source));
    $phone = portalPhone($test->tenant->id, $test->ana->id);
    $urls = portalSign(asPerson($test->ana->id));
    $begun = $test->postJson($urls['options'], ['stroke' => PORTAL_STROKE])->assertOk()->json();
    $test->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $phone->get($begun['options'], $test->ana->id)])
        ->assertOk()->assertJson(['redirect' => $urls['show']]);
    $test->travel(6)->minutes();

    return $urls;
}

it('opens and prints a document whose module page takes a proof only behind one, but shows it signed right after signing', function (): void {
    $urls = signedBehindProof($this);
    $acta = Signature::query()->sole();

    $this->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('document', null)->where('signed.folio', SignatureFolio::of($acta)));
    $this->get(route('signatures.portal.print', ['acme', $acta->id]))->assertRedirect(route('worker.proof.show', 'acme'));
    $this->get($urls['show'])->assertRedirect(route('worker.proof.show', 'acme'));
});

it('lets in without a proof only the document the signature just landed on, never another one of the module', function (): void {
    signedBehindProof($this);

    $this->get(portalSign('acme', 'policy-2')['show'])->assertRedirect(route('worker.proof.show', 'acme'));
});
