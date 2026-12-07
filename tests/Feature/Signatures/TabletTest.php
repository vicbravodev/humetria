<?php

declare(strict_types=1);

use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Signatures\Contracts\SignableSource;
use App\Modules\Signatures\Enums\EvidenceLevel;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Http\Controllers\TabletController;
use App\Modules\Signatures\Http\Requests\TabletIdentifyRequest;
use App\Modules\Signatures\Http\Requests\TabletStepRequest;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Signatures\Support\SignatureFolio;
use App\Modules\Signatures\Support\TabletTicket;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\WorkerAccess\Models\WorkerBadge;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\FakeSignableSource;

mutates(TabletController::class, TabletTicket::class, TabletIdentifyRequest::class, TabletStepRequest::class);

/*
 * «Documentos por firmar» on the center's tablet (spec «Firma por documento» §10): on a screen paired with the center and allowed
 * to take marks, a person identifies with their badge and PIN, opens a document, reads it, draws their signature and confirms
 * with the PIN again: an acta of medium level that keeps the badge. Nothing of anyone before the PIN; the screen remembers nobody:
 * each step spends a ticket of one use, bound to the screen and the badge, and the last one also to the document shown.
 */
const SIGN_TABLET_SECRET = 'the-secret-of-the-signing-tablet-0123456789abcdef';
const SIGN_TABLET_BADGE = 'K7M2Q9XR4T8P';
const SIGN_TABLET_PIN = '482913';
const SIGN_TABLET_STROKE = ['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [10, 10], [20, 5]]]];

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme']);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Ana López']);
    $this->badge = WorkerBadge::factory()->withCode(SIGN_TABLET_BADGE)->withPin(SIGN_TABLET_PIN)->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id]);
    $this->kiosk = signingScreen($this->plant);
    // Ana already signed the jornada agreement of Asistencia, so only the fake module's documents wait for her here.
    agreementAccepted($this->ana->id);

    $this->source = new FakeSignableSource;
    $this->source->askedOf = $this->ana->id;
    $this->source->pending = ['policy-1', 'contract-1'];
    $this->source->offTablet = ['contract-1'];
    app()->instance(FakeSignableSource::class, $this->source);
    app()->tag([FakeSignableSource::class], SignableSource::TAG);
});

function signingScreen(WorkCenter $center, string $secret = SIGN_TABLET_SECRET, bool $mayPunch = true): KioskDevice
{
    return KioskDevice::factory()->create(['tenant_id' => $center->tenant_id, 'work_center_id' => $center->id, 'token_hash' => KioskDevice::hashToken($secret), 'activated_at' => now(), 'may_punch' => $mayPunch]);
}

/** @param  array<string, mixed>  $body */
function atSigningTablet(string $step, array $body = [], ?string $secret = SIGN_TABLET_SECRET, string $slug = 'acme'): TestResponse
{
    $test = test()->withCredentials();

    return ($secret === null ? $test : $test->withCookie('attendance_kiosk', $secret))->postJson("/a/{$slug}/sign/{$step}", $body);
}

/** Another company, Beta, with its own paired screen and a person with a badge: what Acme's tablet must never take. */
function betaSigningTablet(): void
{
    $beta = Tenant::factory()->create(['slug' => 'beta', 'trade_name' => 'Beta']);
    $center = WorkCenter::factory()->for($beta)->create();
    $person = EmployeeFactory::new()->create(['tenant_id' => $beta->id, 'work_center_id' => $center->id]);
    WorkerBadge::factory()->withCode('B3T4B3T4B3T4')->withPin('246810')->create(['tenant_id' => $beta->id, 'employee_id' => $person->id]);
    signingScreen($center, 'the-secret-of-the-screen-of-beta-0123456789');
}

/** Ana identified at the tablet: the ticket of her next step. */
function signingIdentified(): string
{
    return atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertOk()->json('ticket');
}

/** Ana identified and reading `$reference`: the ticket bound to what she was shown. */
function signingOpened(string $reference = 'policy-1'): string
{
    return atSigningTablet('open', ['ticket' => signingIdentified(), 'kind' => FakeSignableSource::KIND, 'reference' => $reference])->assertOk()->json('ticket');
}

/** @param  array<string, mixed>  $overrides */
function signingSigned(string $ticket, array $overrides = []): TestResponse
{
    return atSigningTablet('sign', ['ticket' => $ticket, 'badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN, 'stroke' => SIGN_TABLET_STROKE, ...$overrides]);
}

describe('the screen', function (): void {
    it('without a paired screen it is a 404 before reading the badge', function (?string $secret, Closure $arrange): void {
        $arrange($this);

        test()->withCookies($secret === null ? [] : ['attendance_kiosk' => $secret])->get('/a/acme/sign')->assertNotFound();
        atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => '111111'], $secret)->assertNotFound();
        atSigningTablet('identify', [], $secret)->assertNotFound();
        atSigningTablet('open', [], $secret)->assertNotFound();
        atSigningTablet('sign', [], $secret)->assertNotFound();

        expect($this->badge->refresh()->failed_attempts)->toBe(0);
    })->with([
        'no cookie' => [null, fn () => null],
        'an unknown cookie' => ['not-a-screen', fn () => null],
        'a revoked screen' => [SIGN_TABLET_SECRET, fn (object $test) => $test->kiosk->update(['revoked_at' => now()])],
        'a screen not allowed to take marks' => [SIGN_TABLET_SECRET, fn (object $test) => $test->kiosk->update(['may_punch' => false])],
        'a screen of an archived center' => [SIGN_TABLET_SECRET, fn (object $test) => $test->plant->update(['archived_at' => now()])],
    ]);

    it('shows its page with nothing of anyone and closes by itself after the configured idle time', function (): void {
        config(['signatures.tablet_idle_seconds' => 45]);

        test()->withCookie('attendance_kiosk', SIGN_TABLET_SECRET)->get('/a/acme/sign')->assertOk()
            ->assertHeader('Cache-Control', 'no-store, private')
            ->assertInertia(fn (Assert $page) => $page->component('signatures/tablet')
                ->where('company', 'Acme')
                ->where('center', 'Planta Norte')
                ->where('idleSeconds', 45)
                ->where('kioskUrl', route('attendance.device.kiosk.show', 'acme'))
                ->where('urls', ['identify' => url('a/acme/sign/identify'), 'open' => url('a/acme/sign/open'), 'sign' => url('a/acme/sign/sign')])
                ->missing('documents')
                ->missing('ticket'));
    });

    it('closes by itself after 60 s by default, and lets a document be read for 10 minutes', function (): void {
        expect(config('signatures.tablet_idle_seconds'))->toBe(60)
            ->and(config('signatures.tablet_reading_seconds'))->toBe(600)
            ->and(config('signatures.pending_seconds'))->toBe(60);
    });

    it('a screen of another company is a 404 at this one', function (): void {
        betaSigningTablet();
        $beta = 'the-secret-of-the-screen-of-beta-0123456789';

        test()->withCookie('attendance_kiosk', $beta)->get('/a/acme/sign')->assertNotFound();
        atSigningTablet('identify', ['badge' => 'B3T4B3T4B3T4', 'pin' => '246810'], $beta)->assertNotFound();
        atSigningTablet('open', [], $beta)->assertNotFound();
        atSigningTablet('sign', [], $beta)->assertNotFound();
    });
});

describe('identifying', function (): void {
    it('lists only tablet documents of the identified person', function (): void {
        $bruno = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'name' => 'Bruno Díaz']);
        WorkerBadge::factory()->withCode('B7M2Q9XR4T8P')->withPin('135790')->create(['tenant_id' => $this->tenant->id, 'employee_id' => $bruno->id]);
        agreementAccepted($bruno->id);

        $response = atSigningTablet('identify', ['badge' => 'k7m2-q9xr-4t8p', 'pin' => SIGN_TABLET_PIN])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->json('name'))->toBe('Ana López')
            ->and($response->json('documents'))->toBe([['kind' => FakeSignableSource::KIND, 'reference' => 'policy-1', 'title' => 'Política de prevención', 'label' => 'Documento firmado']])
            ->and($response->json('ticket'))->toBeString()->toHaveLength(40)
            ->and(atSigningTablet('identify', ['badge' => 'B7M2Q9XR4T8P', 'pin' => '135790'])->assertOk()->json('documents'))->toBe([]);
    });

    it('lists the documents of a module whose source the container builds anew each time, as every real module registers it', function (): void {
        app()->bind(FakeSignableSource::class, fn (): FakeSignableSource => clone $this->source);

        expect(atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertOk()->json('documents'))
            ->toBe([['kind' => FakeSignableSource::KIND, 'reference' => 'policy-1', 'title' => 'Política de prevención', 'label' => 'Documento firmado']]);
    });

    it('lists the documents of a module tagged after something that is not a source, skipping only that', function (): void {
        app()->instance(FakeSignableSource::class, new stdClass);
        app()->instance('signatures.later-source', $this->source);
        app()->tag(['signatures.later-source'], SignableSource::TAG);

        expect(atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertOk()->json('documents'))
            ->toBe([['kind' => FakeSignableSource::KIND, 'reference' => 'policy-1', 'title' => 'Política de prevención', 'label' => 'Documento firmado']]);
    });

    it('a person whose profile is still incomplete is recognized, and one whose roster never gave a name is not', function (): void {
        $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);

        expect(atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertOk()->json('name'))->toBe('Ana López');

        $this->ana->update(['name' => null, 'employee_number' => 'E-0001']);

        atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);
    });

    it('leaves out a document signed without a stroke', function (): void {
        $this->source->withStroke = false;

        expect(atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertOk()->json('documents'))->toBe([]);
    });

    it('never lists documents before the PIN', function (array $body): void {
        Log::spy();

        atSigningTablet('identify', $body)->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);

        Log::shouldHaveReceived('info')->with('signatures.tablet_badge_refused', ['kiosk_id' => $this->kiosk->id])->once();
    })->with([
        'a wrong PIN' => [['badge' => SIGN_TABLET_BADGE, 'pin' => '111111']],
        'an unknown badge' => [['badge' => 'ZZZZZZZZZZZZ', 'pin' => SIGN_TABLET_PIN]],
    ]);

    it('asks for a badge and a PIN of six numbers', function (array $body, string $field): void {
        atSigningTablet('identify', $body)->assertUnprocessable()->assertJsonValidationErrors($field);
    })->with([
        'no badge' => [['pin' => SIGN_TABLET_PIN], 'badge'],
        'a badge too long' => [['badge' => str_repeat('A', 33), 'pin' => SIGN_TABLET_PIN], 'badge'],
        'no PIN' => [['badge' => SIGN_TABLET_BADGE], 'pin'],
        'five numbers' => [['badge' => SIGN_TABLET_BADGE, 'pin' => '48291'], 'pin'],
    ]);

    it('never takes the badge of another company', function (): void {
        betaSigningTablet();

        atSigningTablet('identify', ['badge' => 'B3T4B3T4B3T4', 'pin' => '246810'])->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);
    });

    it('wrong PINs here lock the badge everywhere, and then the right one lists nothing', function (): void {
        foreach (range(1, 5) as $try) {
            atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => '111111'])->assertStatus(422);
        }

        expect($this->badge->refresh()->locked_until)->not->toBeNull();
        atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN])->assertStatus(422)->assertExactJson(['reason' => 'not_recognized']);
    });

    it('takes two modules handing out one kind for a wiring error', function (): void {
        app()->instance('second-source', new FakeSignableSource);
        app()->tag(['second-source'], SignableSource::TAG);
        $this->withoutExceptionHandling();

        atSigningTablet('identify', ['badge' => SIGN_TABLET_BADGE, 'pin' => SIGN_TABLET_PIN]);
    })->throws(LogicException::class);
});

describe('opening', function (): void {
    it('gives the document in full with a new ticket', function (): void {
        $response = atSigningTablet('open', ['ticket' => signingIdentified(), 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        expect($response->json('document'))->toBe(['title' => 'Política de prevención', 'text' => $this->source->text, 'fileSha256' => null, 'withStroke' => true])
            ->and($response->json('ticket'))->toBeString()->toHaveLength(40);
    });

    it('never opens a document that is not signed on the tablet, nor one not asked of the person', function (string $reference, Closure $arrange, array $listed): void {
        $arrange($this);

        $response = atSigningTablet('open', ['ticket' => signingIdentified(), 'kind' => FakeSignableSource::KIND, 'reference' => $reference])->assertStatus(422);

        expect($response->json('reason'))->toBe('changed')
            ->and($response->json('document'))->toBeNull()
            ->and(array_column($response->json('documents'), 'reference'))->toBe($listed)
            ->and($response->json('ticket'))->toBeString();
    })->with([
        'the contract' => ['contract-1', fn () => null, ['policy-1']],
        'no longer asked' => ['policy-1', fn (object $test) => $test->source->askedOf = EmployeeFactory::new()->create(['tenant_id' => $test->tenant->id])->id, []],
    ]);

    it('a ticket lives 10 minutes: at 600 s it still opens', function (): void {
        $ticket = signingIdentified();
        $this->travel(600)->seconds();

        atSigningTablet('open', ['ticket' => $ticket, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'])->assertOk();
    });

    it('a ticket older than 600 s starts over', function (): void {
        $ticket = signingIdentified();
        $this->travel(601)->seconds();

        atSigningTablet('open', ['ticket' => $ticket, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'])->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
    });

    it('a ticket of a screen of another company starts over here', function (): void {
        betaSigningTablet();
        $ticket = TabletTicket::issue(KioskDevice::query()->withoutGlobalScopes()->where('token_hash', KioskDevice::hashToken('the-secret-of-the-screen-of-beta-0123456789'))->sole()->id, $this->badge->id);

        atSigningTablet('open', ['ticket' => $ticket, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'])->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
    });

    it('names each field in Spanish when it is missing', function (): void {
        atSigningTablet('open', [])->assertUnprocessable()->assertJsonValidationErrors([
            'ticket' => 'El campo boleto es obligatorio.',
            'kind' => 'El campo tipo de documento es obligatorio.',
            'reference' => 'El campo referencia del documento es obligatorio.',
        ]);
        atSigningTablet('identify', [])->assertUnprocessable()->assertJsonValidationErrors(['badge' => 'El campo gafete es obligatorio.']);
    });

    it('a ticket is spent once', function (): void {
        $ticket = signingIdentified();
        $body = ['ticket' => $ticket, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'];

        atSigningTablet('open', $body)->assertOk();
        atSigningTablet('open', $body)->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
    });

    it('starts over with a ticket of another screen or of a badge no longer good', function (Closure $arrange): void {
        $ticket = signingIdentified();
        $secret = $arrange($this);

        atSigningTablet('open', ['ticket' => $ticket, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1'], $secret)->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
    })->with([
        'another screen' => [function (object $test): string {
            signingScreen($test->plant, 'the-secret-of-another-screen-of-the-plant');

            return 'the-secret-of-another-screen-of-the-plant';
        }],
        'a revoked badge' => [function (object $test): string {
            $test->badge->update(['revoked_at' => now(), 'revoked_reason' => 'revoked_by_hr']);

            return SIGN_TABLET_SECRET;
        }],
    ]);
});

describe('signing', function (): void {
    it('signs with stroke and the PIN again', function (): void {
        $response = signingSigned(signingOpened())->assertOk()->assertHeader('Cache-Control', 'no-store, private');

        $acta = Signature::query()->sole();
        expect($acta->method)->toBe(SignatureMethod::Badge)
            ->and($acta->method->level())->toBe(EvidenceLevel::Medium)
            ->and($acta->only(['signer_employee_id', 'badge_id', 'kind', 'reference', 'text']))->toBe(['signer_employee_id' => $this->ana->id, 'badge_id' => $this->badge->id, 'kind' => FakeSignableSource::KIND, 'reference' => 'policy-1', 'text' => $this->source->text])
            ->and($acta->stroke)->toEqual(SIGN_TABLET_STROKE)
            ->and($this->source->acknowledged)->toBe([['policy-1', $acta->id]])
            ->and($response->json('signed'))->toBe(['title' => 'Política de prevención', 'folio' => SignatureFolio::of($acta)])
            ->and($response->json('name'))->toBe('Ana López')
            ->and($response->json('documents'))->toBeArray()
            ->and($response->json('ticket'))->toBeString();
    });

    it('a person whose profile is still incomplete signs', function (): void {
        $this->ana->update(['area_id' => null, 'job_title' => null, 'gender' => null, 'work_center_id' => null]);

        $response = signingSigned(signingOpened())->assertOk();

        expect(Signature::query()->sole()->signer_name)->toBe('Ana López')
            ->and($response->json('name'))->toBe('Ana López');
    });

    it('a wrong PIN at the last step signs nothing', function (Closure $body): void {
        $ticket = signingOpened();

        $response = signingSigned($ticket, $body($this))->assertStatus(422);

        expect($response->json('reason'))->toBe('not_recognized')
            ->and(Signature::query()->count())->toBe(0)
            ->and($this->source->acknowledged)->toBe([]);

        // The PIN again, with the ticket it was given: the same document, now signed.
        signingSigned($response->json('ticket'))->assertOk();
        expect(Signature::query()->count())->toBe(1);
    })->with([
        'a wrong PIN' => [fn () => ['pin' => '111111']],
        'the badge and PIN of somebody else' => [function (object $test): array {
            $bruno = EmployeeFactory::new()->create(['tenant_id' => $test->tenant->id]);
            WorkerBadge::factory()->withCode('B7M2Q9XR4T8P')->withPin('135790')->create(['tenant_id' => $test->tenant->id, 'employee_id' => $bruno->id]);

            return ['badge' => 'B7M2Q9XR4T8P', 'pin' => '135790'];
        }],
    ]);

    it('an invalid stroke is refused', function (mixed $stroke): void {
        signingSigned(signingOpened(), ['stroke' => $stroke])->assertUnprocessable()->assertJsonValidationErrors('stroke');

        expect(Signature::query()->count())->toBe(0);
    })->with([
        'none' => [null],
        'a point out of the box' => [['w' => 1000, 'h' => 400, 'strokes' => [[[0, 0], [1001, 10]]]]],
        'not a stroke' => ['a picture'],
    ]);

    it('a document changed after it was opened signs nothing', function (): void {
        $ticket = signingOpened();
        $this->source->text = 'Otra versión de la política, que Ana no leyó.';

        $response = signingSigned($ticket)->assertStatus(422);

        expect($response->json('reason'))->toBe('changed')
            ->and($response->json('documents.0.reference'))->toBe('policy-1')
            ->and(Signature::query()->count())->toBe(0)
            ->and($this->source->acknowledged)->toBe([]);
    });

    it('a PIN typed again after a wrong one still signs only the text that was shown', function (): void {
        $ticket = signingOpened();
        $this->source->text = 'Otra versión de la política, que Ana no leyó.';
        $again = signingSigned($ticket, ['pin' => '111111'])->assertStatus(422)->json('ticket');

        expect(signingSigned($again)->assertStatus(422)->json('reason'))->toBe('changed')
            ->and(Signature::query()->count())->toBe(0);
    });

    it('a document withdrawn while it is signed leaves no acta', function (): void {
        $this->source->accepts = false;

        expect(signingSigned(signingOpened())->assertStatus(422)->json('reason'))->toBe('changed')
            ->and(Signature::query()->count())->toBe(0);
    });

    it('signs only with the ticket of an opened document', function (): void {
        signingSigned(signingIdentified())->assertStatus(422)->assertExactJson(['reason' => 'start_over']);

        expect(Signature::query()->count())->toBe(0);
    });

    it('a document can be read for 10 minutes before signing', function (): void {
        $ticket = signingOpened();
        $this->travel(600)->seconds();

        signingSigned($ticket)->assertOk();
    });

    it('wrong PINs at the last step lock the badge, and then the right one signs nothing', function (): void {
        $ticket = signingOpened();
        foreach (range(1, 5) as $try) {
            $ticket = signingSigned($ticket, ['pin' => '111111'])->assertStatus(422)->json('ticket');
        }

        expect($this->badge->refresh()->locked_until)->not->toBeNull();
        signingSigned($ticket)->assertStatus(422);
        expect(Signature::query()->count())->toBe(0)
            ->and($this->source->acknowledged)->toBe([]);
    });

    it('a ticket older than 600 s starts over at the last step', function (): void {
        $ticket = signingOpened();
        $this->travel(601)->seconds();

        signingSigned($ticket)->assertStatus(422)->assertExactJson(['reason' => 'start_over']);
        expect(Signature::query()->count())->toBe(0);
    });

    it('signs once with the same ticket', function (): void {
        $ticket = signingOpened();

        signingSigned($ticket)->assertOk();
        signingSigned($ticket)->assertStatus(422)->assertExactJson(['reason' => 'start_over']);

        expect(Signature::query()->count())->toBe(1);
    });
});
