<?php

declare(strict_types=1);

use App\Modules\Organization\Actions\SubmitSignupRequest;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Http\Controllers\Public\SignupFormController;
use App\Modules\Organization\Http\Middleware\GuardSignup;
use App\Modules\Organization\Http\Middleware\PrivateSignupResponse;
use App\Modules\Organization\Http\Requests\SignupFormRequest;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\OpenedSignupLink;
use App\Modules\Organization\Support\PublicSignupLinks;
use App\Modules\Organization\Support\SignupAddressKey;
use App\Modules\Organization\Support\SignupNotice;
use App\Modules\Organization\Support\SignupTicket;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SignupFormController::class, GuardSignup::class, PrivateSignupResponse::class, SignupFormRequest::class, SubmitSignupRequest::class, PublicSignupLinks::class, OpenedSignupLink::class, SignupAddressKey::class, SignupNotice::class, SignupTicket::class);

// A person opens the link (or the QR) of their work center and asks to be registered: no account, no session, no cookie.
// The token of the address is the credential of the link; a signed ticket stands for the forgery token, a hidden field
// catches bots and every address has its limit. What they send waits for RH.

const SIGNUP_TOKEN = 'Ab12Cd34Ef56Gh78Ij90Kl12Mn34Op56';

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00:00'));
    $this->tenant = Tenant::factory()->create(['slug' => 'aceros', 'trade_name' => 'Aceros del Norte', 'legal_name' => 'Aceros del Norte SA de CV']);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Apodaca']);
    $this->link = SignupLink::factory()->withToken(SIGNUP_TOKEN)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id]);
});

/** The company can send the invitation by WhatsApp: the email is then optional on the form. */
function signupByWhatsApp(Tenant $tenant): void
{
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'whatsapp.templates.worker_invite_v2' => true, 'messaging.recipient_keys' => [1 => base64_encode('a-key')]]);
    TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create();
}

/** A ticket of the form's page, opened as long ago as a person takes to fill it. */
function signupTicket(SignupLink $link): string
{
    $ticket = resolve(SignupTicket::class)->issue($link->id);
    test()->travel(30)->seconds();

    return $ticket;
}

/** @return array<string, mixed> */
function signupForm(SignupLink $link, array $overrides = []): array
{
    return [
        // A ticket given by the test is sent as it is: issuing the page's own would move the clock under it.
        'ticket' => array_key_exists('ticket', $overrides) ? $overrides['ticket'] : signupTicket($link),
        'name' => '  Mariana López Treviño ',
        'mobile' => '81 1234 5678',
        'email' => ' Mariana.Lopez@Example.com ',
        'gender' => 'female',
        'job_title' => ' Operadora de montacargas ',
        'notice' => '1',
        ...$overrides,
    ];
}

function openSignupPage(string $token = SIGNUP_TOKEN): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => '198.51.100.7'])->get('/alta/'.$token);
}

function sendSignup(array $form, string $token = SIGNUP_TOKEN, string $address = '198.51.100.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])->post('/alta/'.$token, $form, ['Accept' => 'application/json', 'Sec-Fetch-Site' => 'same-origin']);
}

function storedSignups(): int
{
    return SignupRequest::query()->withoutGlobalScopes()->count();
}

it('is the address the link gives out', function (): void {
    expect($this->link->address())->toBe(route('signup.show', SIGNUP_TOKEN))
        ->and($this->link->address())->toBe(url('alta/'.SIGNUP_TOKEN));
});

it('opens the form of an open link with the company, its center and what the form asks', function (): void {
    $this->link->update(['area_id' => Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Almacén'])->id]);

    openSignupPage()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('organization-signup/form')
        ->where('company', 'Aceros del Norte')
        ->where('center', 'Planta Apodaca')
        ->where('area', 'Almacén')
        ->where('token', SIGNUP_TOKEN)
        ->where('asksKeyword', false)
        ->where('emailRequired', true)
        ->where('genders', [['value' => 'female', 'label' => 'Mujer'], ['value' => 'male', 'label' => 'Hombre'], ['value' => 'other', 'label' => 'Otro']])
        ->where('noticeVersion', SignupNotice::VERSION)
        ->where('notice', fn (string $notice): bool => str_contains($notice, 'Aceros del Norte'))
        ->where('ticket', fn (string $ticket): bool => resolve(SignupTicket::class)->signedFor($ticket, $this->link->id))
        ->missing('auth')->missing('tenant')->missing('errors'));
});

it('gives the notice the company that answers for the data, where to reach it, how to use the rights and who to complain to', function (): void {
    config(['organization.signup.retention_days' => 45]);

    $notice = SignupNotice::text('Aceros del Norte', 'Aceros del Norte SA de CV', 'Reforma 222, col. Juárez, C.P. 06600, Cuauhtémoc, Ciudad de México');

    expect(SignupNotice::VERSION)->toBe(2)
        ->and($notice)->toContain('Aceros del Norte (Aceros del Norte SA de CV), con domicilio en Reforma 222, col. Juárez, C.P. 06600, Cuauhtémoc, Ciudad de México, es responsable')
        ->and($notice)->toContain('se borran a los 45 días de que Recursos Humanos decide su solicitud, sea que la apruebe o la rechace')
        ->and($notice)->toContain('derechos ARCO')
        ->and($notice)->toContain('por escrito a Recursos Humanos de Aceros del Norte, en Reforma 222')
        ->and($notice)->toContain('Secretaría Anticorrupción y Buen Gobierno')
        ->and($notice)->not->toContain('No los comparte con nadie')
        ->and(SignupNotice::text('Acme', 'Acme', 'Calle 1'))->toContain('Acme, con domicilio en Calle 1, es responsable');
});

it('shows the notice of the form with the legal name and the address of the center', function (): void {
    openSignupPage()->assertInertia(fn (Assert $page) => $page
        ->where('notice', fn (string $notice): bool => str_contains($notice, 'Aceros del Norte SA de CV') && str_contains($notice, $this->plant->address())));
});

it('asks the keyword when RH set one, never showing it, and makes the email optional when the company invites by WhatsApp', function (): void {
    signupByWhatsApp($this->tenant);
    $this->link->update(['keyword' => 'LOBO']);

    openSignupPage()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('asksKeyword', true)
        ->where('emailRequired', false)
        ->where('area', null));

    expect(openSignupPage()->getContent())->not->toContain('LOBO');
});

it('says a paused link is paused, and a closed or expired one takes no one, with the company of the link', function (SignupLinkStatus $status, array $state, string $reason): void {
    $this->link->update(['status' => $status, ...$state]);

    openSignupPage()->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('organization-signup/unavailable')
        ->where('reason', $reason)
        ->where('company', 'Aceros del Norte'));
})->with([
    'paused' => [SignupLinkStatus::Paused, [], 'paused'],
    'closed' => [SignupLinkStatus::Closed, ['closed_at' => '2026-12-11 09:00:00'], 'closed'],
    'expired' => [SignupLinkStatus::Open, ['expires_at' => '2026-12-12 09:59:59'], 'closed'],
    'paused and expired' => [SignupLinkStatus::Paused, ['expires_at' => '2026-12-12 09:59:59'], 'closed'],
]);

it('treats the link of an archived center as closed', function (): void {
    $this->plant->update(['archived_at' => now()->subDay()]);

    openSignupPage()->assertOk()->assertInertia(fn (Assert $page) => $page->component('organization-signup/unavailable')->where('reason', 'closed'));
});

it('answers an unknown link, or one of a company that may not be used, with the same page that names no company', function (Closure $setUp, string $token): void {
    $setUp->call($this);

    openSignupPage($token)->assertNotFound()->assertInertia(fn (Assert $page) => $page
        ->component('organization-signup/unavailable')
        ->where('reason', 'unknown')
        ->where('company', null));
})->with([
    'unknown' => [fn () => null, 'Zz12Cd34Ef56Gh78Ij90Kl12Mn34Op56'],
    'suspended company' => [fn () => $this->tenant->update(['restriction' => TenantRestriction::Suspended, 'restriction_reason' => 'Suspendida', 'restricted_at' => now()]), SIGNUP_TOKEN],
]);

it('does not route an address whose token is not one', function (string $token): void {
    test()->get('/alta/'.$token)->assertNotFound();
})->with(['short' => 'Ab12', 'signs' => 'Ab12Cd34Ef56Gh78Ij90Kl12Mn34Op5-']);

it('starts no session, sets no cookie and tells browsers to keep nothing nor index it, even for a person signed in', function (): void {
    config(['session.driver' => 'database']);
    $before = DB::table('sessions')->count();

    $response = test()->actingAs(memberOf($this->tenant, TenantRole::Owner))->get('/alta/'.SIGNUP_TOKEN)->assertOk();

    expect($response->headers->getCookies())->toBe([])
        ->and(DB::table('sessions')->count())->toBe($before)
        ->and($response->headers->get('Cache-Control'))->toContain('no-store')
        ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer')
        ->and($response->headers->get('X-Robots-Tag'))->toBe('noindex, nofollow');
});

it('keeps what the person sent as a request that waits for RH, and answers as for anyone', function (): void {
    Log::spy();

    sendSignup(signupForm($this->link))->assertCreated()->assertExactJson(['received' => true]);

    $request = SignupRequest::query()->withoutGlobalScopes()->sole();

    expect($request->only(['tenant_id', 'signup_link_id', 'work_center_id', 'name', 'email', 'mobile', 'job_title', 'area_name', 'notice_version', 'decided_at', 'employee_id']))->toBe([
        'tenant_id' => $this->tenant->id, 'signup_link_id' => $this->link->id, 'work_center_id' => $this->plant->id, 'name' => 'Mariana López Treviño',
        'email' => 'mariana.lopez@example.com', 'mobile' => '+528112345678', 'job_title' => 'Operadora de montacargas', 'area_name' => null,
        'notice_version' => SignupNotice::VERSION, 'decided_at' => null, 'employee_id' => null,
    ])
        ->and($request->gender)->toBe(Gender::Female)
        ->and($request->status)->toBe(SignupRequestStatus::Pending);

    // Ids only: never the name, the contact or the keyword.
    Log::shouldHaveReceived('info')->with('signup_request.received', ['signup_request_id' => $request->id, 'signup_link_id' => $this->link->id])->once();
});

it('answers a person who already exists, or who sends it twice, as anyone, and keeps each request apart', function (): void {
    Log::spy();
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'email' => 'mariana.lopez@example.com']);

    sendSignup(signupForm($this->link))->assertCreated()->assertExactJson(['received' => true]);
    sendSignup(signupForm($this->link))->assertCreated()->assertExactJson(['received' => true]);

    $requests = SignupRequest::query()->withoutGlobalScopes()->oldest()->get();

    expect($requests->pluck('duplicate_match')->all())->toBe([SignupMatch::Exists, SignupMatch::Repeated]);

    foreach ($requests as $request) {
        Log::shouldHaveReceived('info')->with('signup_request.received', ['signup_request_id' => $request->id, 'signup_link_id' => $this->link->id])->once();
    }
});

it('takes a mobile alone when the company invites by WhatsApp, and an email alone always', function (bool $whatsApp, array $contact): void {
    if ($whatsApp) {
        signupByWhatsApp($this->tenant);
    }

    sendSignup(signupForm($this->link, $contact))->assertCreated();

    expect(storedSignups())->toBe(1);
})->with([
    'mobile, with WhatsApp' => [true, ['email' => '']],
    'email, with WhatsApp' => [true, ['mobile' => '']],
    'email, without WhatsApp' => [false, ['mobile' => '']],
]);

it('refuses a request that leaves out what the form asks, saying what to fix and never what was written', function (bool $whatsApp, array $changes, string $field, string $message): void {
    if ($whatsApp) {
        signupByWhatsApp($this->tenant);
    }

    sendSignup(signupForm($this->link, $changes))->assertUnprocessable()->assertJsonValidationErrors([$field => $message]);

    expect(storedSignups())->toBe(0);
})->with([
    'no name' => [true, ['name' => '   '], 'name', 'Escriba su nombre completo.'],
    'a name too long' => [true, ['name' => str_repeat('a', 151)], 'name', 'El nombre debe tener como máximo 150 caracteres.'],
    'a name on two lines' => [true, ['name' => "Mariana\nLópez"], 'name', 'Escriba su nombre en una sola línea.'],
    'no contact' => [true, ['mobile' => '', 'email' => ''], 'mobile', 'Escriba su celular o su correo.'],
    'no email where the company cannot use WhatsApp' => [false, ['email' => ''], 'email', 'Escriba su correo: por ahí le llegará su invitación.'],
    'a mobile that is not one' => [true, ['mobile' => '12'], 'mobile', 'Escriba un celular de 10 dígitos.'],
    'an email that is not one' => [true, ['email' => 'mariana@'], 'email', 'Escriba un correo válido, como nombre@correo.com.'],
    'no gender' => [true, ['gender' => ''], 'gender', 'Elija una opción.'],
    'a gender that is not one' => [true, ['gender' => 'robot'], 'gender', 'Elija una opción.'],
    'a job title too long' => [true, ['job_title' => str_repeat('a', 121)], 'job_title', 'El puesto debe tener como máximo 120 caracteres.'],
    'a job title with a tab' => [true, ['job_title' => "Operadora\tde montacargas"], 'job_title', 'Escriba el puesto en una sola línea.'],
    'the notice not accepted' => [true, ['notice' => ''], 'notice', 'Para enviar su solicitud, acepte el aviso de privacidad.'],
]);

it('asks the keyword RH set, read without spaces or case', function (): void {
    $this->link->update(['keyword' => 'LOBO']);

    sendSignup(signupForm($this->link, ['keyword' => '']))->assertUnprocessable()->assertJsonValidationErrors(['keyword' => 'Esa palabra no coincide. Pídala a Recursos Humanos.']);
    sendSignup(signupForm($this->link, ['keyword' => 'OSO']))->assertUnprocessable()->assertJsonValidationErrors(['keyword' => 'Esa palabra no coincide. Pídala a Recursos Humanos.']);
    expect(storedSignups())->toBe(0);

    sendSignup(signupForm($this->link, ['keyword' => ' lobo ']))->assertCreated();
    expect(storedSignups())->toBe(1);
});

it('refuses a send without the ticket of this link\'s page, or one too quick or too old', function (Closure $ticket): void {
    sendSignup(signupForm($this->link, ['ticket' => $ticket->call($this)]))
        ->assertUnprocessable()->assertJsonValidationErrors(['ticket' => 'La página se abrió hace demasiado o demasiado poco. Recargue la página e inténtelo de nuevo.']);

    expect(storedSignups())->toBe(0);
})->with([
    'none' => [fn () => ''],
    'forged' => [fn () => now()->subMinute()->getTimestamp().'.abc'],
    'of another link' => [fn () => signupTicket(SignupLink::factory()->create())],
    'too quick' => [fn () => resolve(SignupTicket::class)->issue($this->link->id)],
    'too old' => [function (): string {
        $ticket = resolve(SignupTicket::class)->issue($this->link->id);
        $this->travel(config()->integer('organization.signup.ticket.max_seconds') + 1)->seconds();

        return $ticket;
    }],
]);

it('answers a bot that filled the hidden field as a person, and keeps nothing', function (): void {
    Log::spy();

    sendSignup(signupForm($this->link, [GuardSignup::HONEYPOT => 'https://spam.example']))->assertCreated()->assertExactJson(['received' => true]);

    expect(storedSignups())->toBe(0);
    Log::shouldHaveReceived('info')->with('signup_request.spam_blocked', ['signup_link_id' => $this->link->id])->once();
});

it('takes no request from a link that is unknown, paused, closed or expired', function (array $state, string $token, int $status, string $message): void {
    $this->link->update($state);

    sendSignup(signupForm($this->link), $token)->assertStatus($status)->assertExactJson(['message' => $message]);

    expect(storedSignups())->toBe(0);
})->with([
    'unknown' => [[], 'Zz12Cd34Ef56Gh78Ij90Kl12Mn34Op56', 404, 'Este enlace ya no está disponible.'],
    'paused' => [['status' => SignupLinkStatus::Paused], SIGNUP_TOKEN, 409, 'Este enlace está pausado por ahora.'],
    'closed' => [['status' => SignupLinkStatus::Closed, 'closed_at' => '2026-12-11 09:00:00'], SIGNUP_TOKEN, 410, 'Este enlace ya no recibe solicitudes.'],
    'expired' => [['expires_at' => '2026-12-12 09:59:59'], SIGNUP_TOKEN, 410, 'Este enlace ya no recibe solicitudes.'],
]);

it('takes a request only from this site', function (): void {
    test()->post('/alta/'.SIGNUP_TOKEN, signupForm($this->link), ['Accept' => 'application/json', 'Sec-Fetch-Site' => 'cross-site'])->assertForbidden();

    expect(storedSignups())->toBe(0);
});

it('ignores what the form does not ask: the center comes from the link and the request always waits', function (): void {
    $other = WorkCenter::factory()->for($this->tenant)->create();

    sendSignup(signupForm($this->link, ['work_center_id' => $other->id, 'status' => 'approved', 'tenant_id' => Tenant::factory()->create()->id, 'curp' => 'LOTM900101MNLPRR09']))->assertCreated();

    expect(SignupRequest::query()->withoutGlobalScopes()->sole()->only(['tenant_id', 'work_center_id', 'status']))
        ->toBe(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'status' => SignupRequestStatus::Pending]);
});

it('limits how many requests one address sends, enough for a whole plant on one network', function (): void {
    config(['organization.signup.rate_limits.submissions_per_hour' => 2]);

    sendSignup(signupForm($this->link))->assertCreated();
    sendSignup(signupForm($this->link))->assertCreated();
    sendSignup(signupForm($this->link))->assertTooManyRequests();
    sendSignup(signupForm($this->link), address: '198.51.100.8')->assertCreated();

    expect(storedSignups())->toBe(3);
});

it('limits how many requests one link takes, whatever the address', function (): void {
    config(['organization.signup.rate_limits.submissions_per_link_per_hour' => 2]);

    sendSignup(signupForm($this->link), address: '198.51.100.1')->assertCreated();
    sendSignup(signupForm($this->link), address: '198.51.100.2')->assertCreated();
    sendSignup(signupForm($this->link), address: '198.51.100.3')->assertTooManyRequests();

    expect(storedSignups())->toBe(2);
});
