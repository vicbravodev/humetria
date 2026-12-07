<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\SignPages;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;
use Laravel\Passkeys\Actions\GenerateRegistrationOptions;
use Laravel\Passkeys\Actions\StorePasskey;
use Laravel\Passkeys\Support\WebAuthn;
use Tests\Support\FakeSignableSource;
use Tests\Support\SoftAuthenticator;
use Webauthn\PublicKeyCredential;

mutates(SignPages::class);

/** A passkey of the account, registered as Fortify registers it; gives the device that holds it. */
function panelPasskey(User $user): SoftAuthenticator
{
    $device = new SoftAuthenticator;
    $options = (new GenerateRegistrationOptions)($user);
    $answer = $device->create(WebAuthn::toBrowserArray($options));
    (new StorePasskey)($user, 'Llave', WebAuthn::fromJson(json_encode($answer, JSON_THROW_ON_ERROR), PublicKeyCredential::class), $options);

    return $device;
}

/** The three addresses of signing `$reference` in the panel of `$tenant`. */
function panelSign(Tenant $tenant, string $reference = 'risk-1'): array
{
    $at = ['tenant' => $tenant, 'kind' => FakeSignableSource::KIND, 'reference' => $reference];

    return ['show' => route('tenant.signatures.show', $at), 'options' => route('tenant.signatures.options', $at), 'store' => route('tenant.signatures.store', $at)];
}

const PANEL_STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

beforeEach(function (): void {
    config(['fortify.passkeys.relying_party_id' => 'localhost', 'fortify.passkeys.allowed_origins' => ['http://localhost']]);
    $this->tenant = Tenant::factory()->create();
    $this->rosa = memberOf($this->tenant, TenantRole::Viewer);

    $this->source = new FakeSignableSource;
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
});

it('a member without a passkey is sent to create one', function (): void {
    $urls = panelSign($this->tenant);

    $this->actingAs($this->rosa)->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('signatures/panel-sign')
        ->where('hasKey', false)
        ->where('securityUrl', route('security.edit'))
        ->where('signed', null));

    $this->actingAs($this->rosa)->postJson($urls['options'], ['stroke' => PANEL_STROKE])->assertStatus(409)->assertJson(['reason' => 'no_key']);
});

it('carries the document in the query, like the portal, never in the path', function (): void {
    expect(panelSign($this->tenant))->toBe([
        'show' => "http://localhost/admin/{$this->tenant->slug}/sign?kind=test.policy&reference=risk-1",
        'options' => "http://localhost/admin/{$this->tenant->slug}/sign/options?kind=test.policy&reference=risk-1",
        'store' => "http://localhost/admin/{$this->tenant->slug}/sign?kind=test.policy&reference=risk-1",
    ]);
});

it('reads the document from the query as strictly as the portal: missing, a list or a stray value is a 404', function (array $query): void {
    panelPasskey($this->rosa);
    $this->actingAs($this->rosa);

    $this->get(route('tenant.signatures.show', $this->tenant).'?'.http_build_query($query))->assertNotFound();
    $this->postJson(route('tenant.signatures.options', $this->tenant).'?'.http_build_query($query), ['stroke' => PANEL_STROKE])->assertNotFound();
})->with([
    'nothing' => [[]],
    'no reference' => [['kind' => FakeSignableSource::KIND]],
    'no kind' => [['reference' => 'risk-1']],
    'a kind as a list' => [['kind' => [FakeSignableSource::KIND], 'reference' => 'risk-1']],
    'a reference as a list' => [['kind' => FakeSignableSource::KIND, 'reference' => ['risk-1']]],
    'a kind without its module' => [['kind' => 'policy', 'reference' => 'risk-1']],
    'a reference with a slash' => [['kind' => FakeSignableSource::KIND, 'reference' => '../risk-1']],
    'a reference too long' => [['kind' => FakeSignableSource::KIND, 'reference' => str_repeat('a', 65)]],
    'a kind nobody hands out' => [['kind' => 'nobody.kind', 'reference' => 'risk-1']],
]);

it('shows the document to read, the pad and where to go back', function (): void {
    panelPasskey($this->rosa);

    $this->actingAs($this->rosa)->get(panelSign($this->tenant)['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('signatures/panel-sign')
        ->where('hasKey', true)
        ->where('document.title', 'Política de prevención')
        ->where('document.text', $this->source->text)
        ->where('document.withStroke', true)
        ->where('returnUrl', '/me')
        ->where('urls.options', panelSign($this->tenant)['options'])
        ->where('urls.store', panelSign($this->tenant)['store']));
});

it('signs with the account key', function (): void {
    $device = panelPasskey($this->rosa);
    $urls = panelSign($this->tenant);
    $this->actingAs($this->rosa);

    $begun = $this->postJson($urls['options'], ['stroke' => PANEL_STROKE])->assertOk()->json();
    $answer = $device->get($begun['options'], $this->rosa->getPasskeyUserHandle());
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $answer])->assertOk()->assertJson(['redirect' => $urls['show']]);

    $acta = Signature::query()->sole();
    expect($acta->signer_user_id)->toBe($this->rosa->id)
        ->and($acta->method)->toBe(SignatureMethod::AccountKey)
        ->and($acta->stroke)->toEqual(PANEL_STROKE)
        ->and($this->source->acknowledged)->toBe([['risk-1', $acta->id]]);

    $this->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('signed.method', 'Firmado con su llave')
        ->where('signed.folio', 'ACT-'.$acta->signed_at->setTimezone('America/Mexico_City')->year.'-'.strtoupper(substr(str_replace('-', '', $acta->id), -8)))
        ->where('signed.actaUrl', route('tenant.signatures.print', [$this->tenant, $acta->id]))
        ->where('signed.returnUrl', '/me')
        ->has('signed.signedAt'));
});

it('hands the module the document as it was signed, answer included, never one found again', function (): void {
    $source = new class($this->source) implements SignableSource
    {
        /** @var list<string> the text of each document acknowledged */
        public array $texts = [];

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
            $this->texts[] = $document->text;

            return true;
        }

        public function pendingFor(Signer $signer): array
        {
            return [];
        }

        public function pendingCount(): int
        {
            return 0;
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
    app()->instance(FakeSignableSource::class, $source);
    $device = panelPasskey($this->rosa);
    $urls = panelSign($this->tenant);
    $this->actingAs($this->rosa);

    $begun = $this->postJson($urls['options'], ['stroke' => PANEL_STROKE, 'answer' => ['acepto' => 'sí']])->assertOk()->json();
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $device->get($begun['options'], $this->rosa->getPasskeyUserHandle())])->assertOk();

    expect($source->texts)->toBe([$this->source->text."\nRespuesta: ".json_encode(['acepto' => 'sí'], JSON_THROW_ON_ERROR)]);
});

it('signs without a stroke when the person cannot draw', function (): void {
    $device = panelPasskey($this->rosa);
    $urls = panelSign($this->tenant);
    $this->actingAs($this->rosa);

    $begun = $this->postJson($urls['options'], ['stroke' => null])->assertOk()->json();
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $device->get($begun['options'], $this->rosa->getPasskeyUserHandle())])->assertOk();

    expect(Signature::query()->sole()->stroke)->toBeNull();
});

it('refuses an invalid stroke, or one on a document signed without it, with 422', function (array $body, bool $withStroke): void {
    panelPasskey($this->rosa);
    $this->source->withStroke = $withStroke;

    $this->actingAs($this->rosa)->postJson(panelSign($this->tenant)['options'], $body)->assertUnprocessable();
})->with([
    'a point out of the box' => [['stroke' => ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [1001, 10]]]]], true],
    'a box of another size' => [['stroke' => ['w' => 500, 'h' => 200, 'strokes' => [[[0, 0], [10, 10]]]]], true],
    'no stroke key' => [[], true],
    'a stroke on a document without one' => [['stroke' => PANEL_STROKE], false],
]);

it('never turns a failure of another kind into the stroke\'s error', function (): void {
    panelPasskey($this->rosa);
    $this->mock(DocumentSignatures::class)->shouldReceive('beginWithAccountKey')->andThrow(new InvalidArgumentException('Another failure.'));
    $this->withoutExceptionHandling();

    expect(fn () => $this->actingAs($this->rosa)->postJson(panelSign($this->tenant)['options'], ['stroke' => PANEL_STROKE]))->toThrow(InvalidArgumentException::class, 'Another failure.');
});

it('says the key was not recognized, and that the document changed', function (): void {
    $device = panelPasskey($this->rosa);
    $urls = panelSign($this->tenant);
    $this->actingAs($this->rosa);

    $begun = $this->postJson($urls['options'], ['stroke' => PANEL_STROKE])->json();
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $device->get($begun['options'], $this->rosa->getPasskeyUserHandle(), tamper: true)])
        ->assertUnprocessable()->assertJson(['reason' => 'unverified']);

    $begun = $this->postJson($urls['options'], ['stroke' => PANEL_STROKE])->json();
    $this->source->text = 'Otra versión de la política.';
    $this->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $device->get($begun['options'], $this->rosa->getPasskeyUserHandle())])
        ->assertConflict()->assertJson(['reason' => 'changed']);

    expect(Signature::query()->count())->toBe(0);
});

it('never completes on one document a signature begun for another', function (): void {
    $device = panelPasskey($this->rosa);
    $this->actingAs($this->rosa);

    $begun = $this->postJson(panelSign($this->tenant, 'risk-1')['options'], ['stroke' => PANEL_STROKE])->json();
    $this->postJson(panelSign($this->tenant, 'risk-2')['store'], ['pending' => $begun['pending'], 'credential' => $device->get($begun['options'], $this->rosa->getPasskeyUserHandle())])
        ->assertNotFound();

    expect(Signature::query()->count())->toBe(0)->and($this->source->acknowledged)->toBe([]);
});

it('never completes a signature another account began', function (): void {
    panelPasskey($this->rosa);
    $urls = panelSign($this->tenant);
    $other = memberOf($this->tenant, TenantRole::Hr);
    $device = panelPasskey($other);

    $begun = $this->actingAs($other)->postJson($urls['options'], ['stroke' => PANEL_STROKE])->json();
    $answer = $device->get($begun['options'], $other->getPasskeyUserHandle());
    $this->actingAs($this->rosa)->postJson($urls['store'], ['pending' => $begun['pending'], 'credential' => $answer])->assertNotFound();

    expect(Signature::query()->count())->toBe(0);
});

it('two modules that hand out the same kind are a wiring error, not a page', function (): void {
    app()->instance('test.second-source', new FakeSignableSource);
    app()->tag(['test.second-source'], SignableSource::TAG);

    $this->withoutExceptionHandling()->actingAs($this->rosa)->get(panelSign($this->tenant)['show']);
})->throws(LogicException::class, 'Two modules hand out the kind test.policy.');

it('a document not asked of the account, or of a kind nobody hands out, is a 404', function (): void {
    panelPasskey($this->rosa);
    $this->source->askedOf = '0b8a3f43-5c1e-4b8d-9a65-2f1d3c4b5a69';
    $this->actingAs($this->rosa);

    $this->get(panelSign($this->tenant)['show'])->assertNotFound();
    $this->postJson(panelSign($this->tenant)['options'], ['stroke' => PANEL_STROKE])->assertNotFound();
    $this->get(route('tenant.signatures.show', ['tenant' => $this->tenant, 'kind' => 'nobody.kind', 'reference' => 'risk-1']))->assertNotFound();
});

it('is closed to whoever is not a member of the company', function (): void {
    $stranger = memberOf(Tenant::factory()->create(), TenantRole::Owner);

    $this->actingAs($stranger)->get(panelSign($this->tenant)['show'])->assertNotFound();
});

it('refused while impersonating', function (): void {
    $superadmin = superadmin();
    $owner = ownerOf($this->tenant);
    panelPasskey($owner);
    $this->actingAs($superadmin)->post(route('companies.impersonate', $this->tenant), supportEntry());
    $urls = panelSign($this->tenant);

    $this->get($urls['show'])->assertNotFound();
    $this->postJson($urls['options'], ['stroke' => PANEL_STROKE])->assertNotFound();
    $this->postJson($urls['store'], ['pending' => '0b8a3f43-5c1e-4b8d-9a65-2f1d3c4b5a69', 'credential' => []])->assertNotFound();
});

it('prints the acta only with the source\'s ability and audits it', function (): void {
    workIn($this->tenant);
    $theirs = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'signer_name' => 'Bruno Díaz', 'text' => 'Texto de la evaluación 7.']);
    $own = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'signer_user_id' => $this->rosa->id, 'signer_name' => 'Rosa']);
    $owner = ownerOf($this->tenant);

    $this->actingAs($this->rosa)->get(route('tenant.signatures.print', [$this->tenant, $theirs->id]))->assertForbidden();
    expect(AuditEntry::query()->where('event', 'signatures.printed')->count())->toBe(0);

    $this->actingAs($this->rosa)->get(route('tenant.signatures.print', [$this->tenant, $own->id]))->assertOk()->assertSee('Rosa');
    $this->actingAs($owner)->get(route('tenant.signatures.print', [$this->tenant, $theirs->id]))->assertOk()
        ->assertSee('Acta de firma')
        ->assertSee('Texto de la evaluación 7.')
        ->assertSee('Bruno Díaz')
        ->assertSee($theirs->manifest_sha256)
        ->assertSee(SignatureFolio::of($theirs))
        ->assertSee('Firmado con su llave');

    expect(AuditEntry::query()->where('event', 'signatures.printed')->pluck('subject_id')->all())->toEqualCanonicalizing([$own->id, $theirs->id]);
});

it('prints someone else\'s acta only when its source lets the account see that one, and always the signer\'s own', function (): void {
    workIn($this->tenant);
    $owner = ownerOf($this->tenant);
    $hidden = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'reference' => 'risk-of-another-center']);
    $own = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => FakeSignableSource::KIND, 'reference' => 'risk-of-another-center', 'signer_user_id' => $owner->id]);
    $this->source->unprintable = ['risk-of-another-center'];

    // As the module's own pages answer for a record the account may not see.
    $this->actingAs($owner)->get(route('tenant.signatures.print', [$this->tenant, $hidden->id]))->assertNotFound();
    $this->actingAs($owner)->get(route('tenant.signatures.print', [$this->tenant, $own->id]))->assertOk();

    expect($this->source->printAskedOf)->toBe([['risk-of-another-center', $owner->id]])
        ->and(AuditEntry::query()->where('event', 'signatures.printed')->pluck('subject_id')->all())->toBe([$own->id]);
});

it('prints no acta of another company', function (): void {
    $other = Tenant::factory()->create();
    $acta = Signature::factory()->account()->create(['tenant_id' => $other->id, 'kind' => FakeSignableSource::KIND]);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.signatures.print', [$this->tenant, $acta->id]))->assertNotFound();
});
