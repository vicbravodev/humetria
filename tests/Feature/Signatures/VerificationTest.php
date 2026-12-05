<?php

declare(strict_types=1);

use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Data\Stroke;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\ActaPrint;
use App\Modules\Signatures\Support\DocumentKinds;
use App\Modules\Signatures\Support\StoredAssertion;
use App\Modules\Signatures\Support\VerificationQr;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerKeys;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;

mutates(VerificationQr::class, DocumentKinds::class, StoredAssertion::class);

/*
 * The QR of a printed acta opens a public page (no account, no session, no cookie) that says whose company, what kind of
 * document, when, how, its hash, the signer's initials and whether the signature still verifies. Never the text, the stroke
 * nor the full name; an unknown code is a plain 404; throttled per address; nobody indexes it.
 */

beforeEach(function (): void {
    $this->travelTo('2026-12-05 16:42:00');
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Autopartes Demo']);
});

/** An acta Juana really signed with her key (the fake module's policy, with a sentinel in its text). */
function keySignedActa(Tenant $tenant): Signature
{
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    workIn($tenant);
    $juana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'name' => 'Juana Pérez Ruiz']);
    $phone = new SoftAuthenticator;
    $keys = resolve(WorkerKeys::class);
    $key = $keys->verifyRegistration($juana->id, $phone->create($keys->registrationOptions($juana->id, 'Juana')));
    WorkerCredential::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $juana->id, 'credential_id' => $key?->credentialId, 'public_key' => $key?->publicKey]);

    $source = new FakeSignableSource;
    $source->text = 'Recibí la Política secreta 7 y la leí completa.';
    app()->instance(FakeSignableSource::class, $source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
    $signing = resolve(DocumentSignatures::class);
    $pending = $signing->beginWithWorkerKey($source->find(FakeSignableSource::KIND, 'policy-1', Signer::person($juana->id)), $juana->id, Stroke::fromInput(['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10]]]]));
    $result = $signing->complete($pending->id, $phone->get($pending->options, $juana->id), fn (): bool => true);

    return Signature::query()->withoutGlobalScope('tenant')->findOrFail($result->signatureId);
}

/** The page's props as one JSON string with its accents as written, to look for what must never be in them. */
function verificationProps(TestResponse $response): string
{
    return (string) json_encode($response->viewData('page')['props'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

it('lives at /v/{code} and is named', function (): void {
    expect(route('signatures.verify', 'abcdefghij0123456789wxyz', absolute: false))->toBe('/v/abcdefghij0123456789wxyz');
});

it('shows company, document kind, date, method, hash, whether it verifies and the abbreviated name', function (): void {
    $acta = keySignedActa($this->tenant);

    $this->get(route('signatures.verify', $acta->verification_code))->assertOk()
        ->assertHeader('Cache-Control', 'no-store, private')
        ->assertHeader('Referrer-Policy', 'no-referrer')
        ->assertHeaderMissing('Set-Cookie')
        ->assertInertia(fn (Assert $page) => $page
            ->component('signatures/verify')
            ->where('brand.name', 'Autopartes Demo')
            ->where('acta', [
                'company' => 'Autopartes Demo',
                'kind' => 'Documento firmado',
                'signedAt' => '5 de diciembre de 2026, 10:42 (hora de México)',
                'method' => 'Firmado con su llave',
                'signer' => 'J. P. R.',
                'hash' => $acta->manifest_sha256,
            ])
            ->where('verdict', [
                'verifies' => true,
                'title' => 'La firma verifica',
                'detail' => 'El registro coincide con su huella y la firma de la llave de acceso corresponde a esa huella.',
            ]));
});

it('never shows the text, the stroke nor the full name', function (): void {
    $acta = keySignedActa($this->tenant);

    $response = $this->get(route('signatures.verify', $acta->verification_code))->assertOk()
        ->assertDontSee('Política secreta 7')
        ->assertDontSee('Juana Pérez Ruiz')
        ->assertDontSee('stroke');

    expect(verificationProps($response))->not->toContain('Política secreta 7')
        ->not->toContain('Juana')
        ->not->toContain('Pérez')
        ->not->toContain('stroke')
        ->not->toContain($acta->title)
        ->not->toContain($acta->id);
});

it('says it does not verify when the stored assertion does not hold', function (): void {
    // The factory's key answer is made up: it signs nothing.
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'n0tverif1edn0tverif1ed00']);

    $this->get(route('signatures.verify', 'n0tverif1edn0tverif1ed00'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('acta.hash', $acta->manifest_sha256)
            ->where('verdict', [
                'verifies' => false,
                'title' => 'La firma no verifica',
                'detail' => 'El registro no coincide con su huella o la llave no firmó esa huella. No lo tome como válido: pida a la empresa el original.',
            ]));
});

it('says a tablet acta checks its fingerprint only, with no key to check', function (): void {
    Signature::factory()->badge()->create(['tenant_id' => $this->tenant->id, 'kind' => 'disclosure.policy', 'verification_code' => 'tablet0000000000000000aa']);

    $this->get(route('signatures.verify', 'tablet0000000000000000aa'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page
            ->where('acta.method', 'Firmado en la tableta')
            ->where('acta.kind', 'Acuse de política')
            ->where('verdict', [
                'verifies' => true,
                'title' => 'El registro verifica',
                'detail' => 'Se firmó en la tableta con gafete y PIN: se comprobó la huella del registro. No hay llave de acceso que comprobar.',
            ]));
});

it('says the fingerprint verifies but the text is no longer available when it cannot be decrypted', function (): void {
    Signature::factory()->badge()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'lost0000000000000000text']);
    Signature::encryptUsing(new Encrypter(random_bytes(32), 'aes-256-cbc'));

    try {
        $this->get(route('signatures.verify', 'lost0000000000000000text'))->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('verdict', [
                'verifies' => true,
                'title' => 'La huella verifica',
                'detail' => 'El registro coincide con la huella guardada, pero el texto del documento ya no está disponible para compararlo.',
            ]));
    } finally {
        Signature::encryptUsing(null);
    }
});

it('an unknown code gets the same neutral 404', function (): void {
    Signature::factory()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'known0000000000000000000']);

    $unknown = $this->get(route('signatures.verify', 'unknown00000000000000000'))->assertNotFound();
    $odd = $this->get('/v/'.rawurlencode('a b'))->assertNotFound();

    expect($unknown->viewData('page')['props']['brand'] ?? null)->toBeNull()
        ->and($unknown->viewData('page')['component'])->toBe($odd->viewData('page')['component']);
});

it('answers a code of the wrong shape with the same neutral 404, without asking the database', function (string $path): void {
    $unknown = $this->get(route('signatures.verify', 'unknown00000000000000000'))->assertNotFound();
    DB::enableQueryLog();

    $odd = $this->get($path)->assertNotFound();

    expect(DB::getQueryLog())->toBe([])
        ->and($odd->viewData('page')['component'])->toBe($unknown->viewData('page')['component'])
        ->and($odd->viewData('page')['props']['brand'] ?? null)->toBeNull();
})->with([
    'too long' => '/v/'.str_repeat('a', 25),
    'too short' => '/v/'.str_repeat('a', 23),
    'uppercase' => '/v/'.strtoupper('unknown00000000000000000'),
]);

it('never asks the database for a badly encoded code: the framework refuses the address first, as for any page', function (): void {
    DB::enableQueryLog();

    // ValidatePathEncoding, global in Laravel, answers 400 to a path that is not UTF-8, before any route.
    $this->get('/v/%C3%28')->assertBadRequest();
    $this->get('/c/%C3%28')->assertBadRequest();

    expect(DB::getQueryLog())->toBe([]);
});

it('finds the acta of any company by its code alone', function (): void {
    $other = Tenant::factory()->create(['trade_name' => 'Textiles del Bajío']);
    workIn($this->tenant);
    Signature::factory()->badge()->create(['tenant_id' => $other->id, 'verification_code' => 'other0000000000000000000']);

    $this->get(route('signatures.verify', 'other0000000000000000000'))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('acta.company', 'Textiles del Bajío')->where('brand.name', 'Textiles del Bajío'));
});

it('is throttled', function (): void {
    Signature::factory()->badge()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'throttle0000000000000000']);

    for ($i = 0; $i < 30; $i++) {
        $this->get(route('signatures.verify', 'throttle0000000000000000'))->assertOk();
    }

    $this->get(route('signatures.verify', 'throttle0000000000000000'))->assertTooManyRequests();
});

it('sends noindex', function (): void {
    Signature::factory()->badge()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'noindex00000000000000000']);

    $this->get(route('signatures.verify', 'noindex00000000000000000'))->assertOk()->assertHeader('X-Robots-Tag', 'noindex, nofollow');
});

it('prints the QR of the verification page on the acta', function (): void {
    workIn($this->tenant);
    $acta = Signature::factory()->create(['tenant_id' => $this->tenant->id, 'verification_code' => 'printed00000000000000000']);
    $url = route('signatures.verify', 'printed00000000000000000');

    $html = resolve(ActaPrint::class)->view($acta, null)->render();

    expect($html)->toContain(VerificationQr::dataUri($url))->toContain($url)
        ->and(VerificationQr::dataUri($url))->toStartWith('data:image/svg+xml;base64,')
        ->and(base64_decode(substr(VerificationQr::dataUri($url), strlen('data:image/svg+xml;base64,')), true))->toContain('<svg');
});

it('names each kind of document as the spec does, and any other plainly', function (string $kind, string $label): void {
    expect(DocumentKinds::label($kind))->toBe($label);
})->with([
    ['disclosure.policy', 'Acuse de política'],
    ['telework.document', 'Acuse de documento de teletrabajo'],
    ['telework.equipment', 'Respuesta sobre equipo'],
    ['telework.visit', 'Autorización de visita'],
    ['telework.certificate', 'Constancia «la norma no aplica»'],
    ['seating.risks', 'Acuse de riesgos (Ley Silla)'],
    ['seating.assessment', 'Evaluación de riesgo (Ley Silla)'],
    ['seating.certificate', 'Constancia «la norma no aplica»'],
    ['leave.statement', 'Constancia anual de vacaciones'],
    ['onboarding.contract', 'Acuse del contrato'],
    ['attendance.agreement', 'Acuerdo de registro de jornada'],
    ['attendance.week', 'Confirmación u objeción de semana'],
    ['test.policy', 'Documento firmado'],
]);
