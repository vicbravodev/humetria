<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\FileDataRequest;
use App\Modules\Recruitment\Actions\OpposeAi;
use App\Modules\Recruitment\Actions\WithdrawApplication;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Http\Controllers\Public\CandidateStatusController;
use App\Modules\Recruitment\Jobs\ApplicationReceived as ApplicationReceivedJob;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateAccessToken;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\ApplicationReceived;
use App\Modules\Recruitment\Notifications\CandidateLink;
use App\Modules\Recruitment\Notifications\DataRequestReceived;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateStatusPage;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Http\Request;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie;

mutates(CandidateLinks::class, CandidateStatusPage::class, CandidateStatusController::class, App\Modules\Recruitment\Http\Requests\CandidateDataRequestRequest::class, WithdrawApplication::class, FileDataRequest::class, OpposeAi::class, App\Modules\Recruitment\Actions\LeaveTalentPool::class, App\Modules\Recruitment\Jobs\SendCandidateLink::class);

// A candidate without an account follows their applications from a personal link: the email's link is good once and opens a
// cookie of an hour, only under its own address; from there they withdraw, ask for their data or oppose the AI.

beforeEach(function (): void {
    // 19:00 in UTC is 13:00 in Mexico City; the legal clock counts from the local day.
    $this->travelTo('2026-11-27 19:00:00');
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    workIn($this->tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = statusVacancy($this->tenant, 'tecnico', 'Técnico electricista');
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rogelio Cantú', 'email' => 'rogelio@example.com']);
    $this->application = Application::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => $this->vacancy->id]);
});

/** An open vacancy with a stage of each type, named as only the company calls them. */
function statusVacancy(Tenant $tenant, string $slug, string $title): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'slug' => $slug, 'title' => $title]);

    foreach (StageType::cases() as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'name' => "Interna {$type->value}", 'position' => $position]);
    }

    return $vacancy;
}

function statusStageOf(Vacancy $vacancy, StageType $type): string
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->valueOrFail('id');
}

function pathOf(string $url): string
{
    return (string) parse_url($url, PHP_URL_PATH);
}

/** Spends the link as the person's «Ver mi postulación» does. */
function openLink(string $url, string $address = '198.51.100.7'): TestResponse
{
    return test()->withServerVariables(['REMOTE_ADDR' => $address])->post(pathOf($url), [], ['Sec-Fetch-Site' => 'same-origin']);
}

function accessCookie(TestResponse $response): Cookie
{
    return collect($response->headers->getCookies())->sole(fn (Cookie $cookie): bool => $cookie->getName() === 'candidate_access');
}

/** The status page, as the browser asks for it with the cookie (raw: these pages encrypt nothing); an empty one is none. */
function statusPage(?string $cookie, string $company = 'acme'): TestResponse
{
    return test()->withUnencryptedCookie('candidate_access', $cookie ?? '')->get("/empleos/{$company}/seguimiento");
}

function signedIn(Candidate $candidate): string
{
    return (string) accessCookie(openLink(resolve(CandidateLinks::class)->issue($candidate)))->getValue();
}

function statusPost(string $path, ?string $cookie, array $data = [], string $site = 'same-origin'): TestResponse
{
    return test()->withUnencryptedCookie('candidate_access', $cookie ?? '')->post($path, $data, ['Sec-Fetch-Site' => $site]);
}

it('the status addresses resolve to the status routes, not to the vacancy page', function (string $method, string $path, string $name): void {
    expect(Route::getRoutes()->match(Request::create($path, $method))->getName())->toBe($name);
})->with([
    ['GET', '/empleos/acme/seguimiento', 'careers.status.show'],
    ['GET', '/empleos/acme/seguimiento/'.str_repeat('a1', 32), 'careers.status.enter'],
    ['POST', '/empleos/acme/seguimiento/'.str_repeat('a1', 32), 'careers.status.open'],
    ['POST', '/empleos/acme/seguimiento/datos', 'careers.status.data'],
    ['POST', '/empleos/acme/seguimiento/ia', 'careers.status.ai'],
    ['POST', '/empleos/acme/seguimiento/bolsa', 'careers.status.pool'],
    ['POST', '/empleos/acme/seguimiento/bolsa/salir', 'careers.status.pool.leave'],
    ['POST', '/empleos/acme/seguimiento/ofertas/0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b/aceptar', 'careers.status.offers.accept'],
    ['POST', '/empleos/acme/seguimiento/ofertas/0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b/declinar', 'careers.status.offers.decline'],
    ['POST', '/empleos/acme/seguimiento/nuevo-enlace', 'careers.status.link'],
    ['POST', '/empleos/acme/seguimiento/0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b/retirar', 'careers.status.withdraw'],
]);

it('a company without Reclutamiento answers 404 on every status address', function (string $method, string $path): void {
    $url = resolve(CandidateLinks::class)->issue($this->candidate);
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config('app.display_timezone')));

    test()->call($method, str_replace('{link}', pathOf($url), $path), [], [], [], ['HTTP_SEC_FETCH_SITE' => 'same-origin'])->assertNotFound();
})->with([
    ['GET', '{link}'],
    ['POST', '{link}'],
    ['GET', '/empleos/acme/seguimiento'],
    ['POST', '/empleos/acme/seguimiento/datos'],
    ['POST', '/empleos/acme/seguimiento/ia'],
    ['POST', '/empleos/acme/seguimiento/bolsa'],
    ['POST', '/empleos/acme/seguimiento/bolsa/salir'],
    ['POST', '/empleos/acme/seguimiento/ofertas/0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b/aceptar'],
    ['POST', '/empleos/acme/seguimiento/0b4f2a8e-1c3d-4e5f-8a9b-0c1d2e3f4a5b/retirar'],
    ['POST', '/empleos/acme/seguimiento/nuevo-enlace'],
]);

it('the link is a random token of 32 bytes kept only as its sha256, good for 7 days', function (): void {
    $url = resolve(CandidateLinks::class)->issue($this->candidate);
    $token = basename(pathOf($url));
    $row = CandidateAccessToken::query()->withoutGlobalScopes()->sole();

    expect(pathOf($url))->toBe("/empleos/acme/seguimiento/{$token}")
        ->and($token)->toMatch('/^[0-9a-f]{64}$/')
        ->and($row->token_hash)->toBe(hash('sha256', $token))
        ->and($row->candidate_id)->toBe($this->candidate->id)
        ->and($row->expires_at->toIso8601String())->toBe(now()->addDays(7)->toIso8601String())
        ->and($row->used_at)->toBeNull();
});

it('GET does not consume the token', function (): void {
    $url = resolve(CandidateLinks::class)->issue($this->candidate);

    $this->get(pathOf($url))->assertOk()->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link')->where('company', 'Acme Industrial')->missing('token'));
    $this->get(pathOf($url))->assertOk()->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link'));

    expect(CandidateAccessToken::query()->withoutGlobalScopes()->sole()->used_at)->toBeNull()
        ->and($this->get(pathOf($url))->headers->getCookies())->toBe([]);
});

it('POST consumes it once; a second POST shows link-expired', function (): void {
    $url = resolve(CandidateLinks::class)->issue($this->candidate);

    openLink($url)->assertRedirect('/empleos/acme/seguimiento');
    expect(CandidateAccessToken::query()->withoutGlobalScopes()->sole()->used_at?->toIso8601String())->toBe(now()->toIso8601String());

    $again = openLink($url)->assertRedirect(pathOf($url));
    expect($again->headers->getCookies())->toBe([]);

    $this->get(pathOf($url))->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link-expired')
        ->where('company', 'Acme Industrial')->where('requestUrl', route('careers.status.link', 'acme')));
});

it('a link that is unknown, expired or of another company opens nothing', function (string $case): void {
    $url = match ($case) {
        'unknown' => route('careers.status.enter', ['acme', str_repeat('0f', 32)]),
        'expired' => tap(resolve(CandidateLinks::class)->issue($this->candidate), fn () => $this->travel(7)->days()),
        'another company' => str_replace('/acme/', '/beta/', resolve(CandidateLinks::class)->issue($this->candidate)),
    };
    Tenant::factory()->create(['slug' => 'beta']);

    $this->get(pathOf($url))->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link-expired'));
    expect(openLink($url)->headers->getCookies())->toBe([]);
})->with(['unknown', 'expired', 'another company']);

it('a new link invalidates the old', function (): void {
    $old = resolve(CandidateLinks::class)->issue($this->candidate);
    $new = resolve(CandidateLinks::class)->issue($this->candidate);

    expect(openLink($old)->headers->getCookies())->toBe([]);
    openLink($new)->assertRedirect('/empleos/acme/seguimiento');
});

it('the cookie only works under its path and for 60 minutes', function (): void {
    $cookie = accessCookie(openLink(resolve(CandidateLinks::class)->issue($this->candidate)));

    expect($cookie->getPath())->toBe('/empleos/acme/seguimiento')
        ->and($cookie->isHttpOnly())->toBeTrue()
        ->and($cookie->isSecure())->toBeTrue()
        ->and($cookie->getSameSite())->toBe(Cookie::SAMESITE_LAX)
        ->and($cookie->getExpiresTime())->toBe(now()->addMinutes(60)->getTimestamp());

    statusPage((string) $cookie->getValue())->assertOk()->assertHeader('Cache-Control', 'no-store, private')
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/public/status'));

    // Another company never takes it, nor a value someone altered.
    Tenant::factory()->create(['slug' => 'beta']);
    statusPage((string) $cookie->getValue(), 'beta')->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link-expired'));
    statusPage(str_replace($this->candidate->id, Candidate::factory()->create(['tenant_id' => $this->tenant->id])->id, (string) $cookie->getValue()))->assertStatus(410);
    statusPage(null)->assertStatus(410);

    $this->travel(59)->minutes();
    statusPage((string) $cookie->getValue())->assertOk();
    $this->travel(61)->seconds();
    statusPage((string) $cookie->getValue())->assertStatus(410)->assertInertia(fn (Assert $page) => $page->component('recruitment/public/link-expired'));
});

it('the boards and vacancy pages still set no cookie', function (): void {
    signedIn($this->candidate);

    expect($this->get('/empleos/acme')->headers->getCookies())->toBe([])
        ->and($this->get('/empleos/acme/tecnico')->headers->getCookies())->toBe([]);
});

it('names each stage and what it means in the candidate\'s words', function (StageType $type, string $stage, string $message): void {
    $this->application->update(['pipeline_stage_id' => statusStageOf($this->vacancy, $type)]);

    statusPage(signedIn($this->candidate))->assertInertia(fn (Assert $page) => $page->where('applications.0.stage', $stage)->where('applications.0.message', $message));
})->with([
    'applied' => [StageType::Applied, 'Recibida', 'Recibimos su postulación. La empresa la revisará pronto.'],
    'screening' => [StageType::Screening, 'En revisión', 'La empresa está revisando su perfil.'],
    'interview' => [StageType::Interview, 'Entrevista', 'La empresa quiere conocerle en una entrevista. Le escribirá para acordar el día y la hora.'],
    'assessment' => [StageType::Assessment, 'Evaluación', 'Está en la etapa de evaluación. La empresa le dirá qué sigue.'],
    'offer' => [StageType::Offer, 'Oferta', 'Le hicimos una oferta. Revísela y díganos si la acepta.'],
    'hired' => [StageType::Hired, 'Contratación', 'La empresa decidió contratarle. Le escribirá con los siguientes pasos.'],
]);

it('shows each application in the candidate\'s words, never the internal stage names nor why it ended', function (): void {
    $this->application->update(['pipeline_stage_id' => statusStageOf($this->vacancy, StageType::Interview)]);
    $ended = Application::factory()->rejected()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'vacancy_id' => statusVacancy($this->tenant, 'almacen', 'Almacenista')->id, 'applied_at' => now()->addMinute()]);
    $other = Application::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id]);

    $response = statusPage(signedIn($this->candidate))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('recruitment/public/status')
        ->where('company', 'Acme Industrial')
        ->has('applications', 2)
        ->where('applications.0', [
            'id' => $this->application->id, 'vacancy' => 'Técnico electricista', 'state' => 'active', 'stage' => 'Entrevista', 'step' => 3,
            'stages' => ['done', 'done', 'current', 'pending', 'pending', 'pending'],
            'message' => 'La empresa quiere conocerle en una entrevista. Le escribirá para acordar el día y la hora.',
            'withdrawUrl' => route('careers.status.withdraw', ['acme', $this->application->id]), 'offer' => null,
        ])
        ->where('applications.1.id', $ended->id)
        ->where('applications.1.state', 'ended')
        ->where('applications.1.message', 'El proceso terminó. Gracias por su interés.')
        ->where('applications.1.withdrawUrl', null)
        ->where('dataRequests', ['access' => null, 'rectification' => null, 'cancellation' => null, 'opposition' => null])
        ->where('opposesAi', false)
        ->where('dataRequestDays', 20)
        ->where('urls', ['data' => route('careers.status.data', 'acme'), 'ai' => route('careers.status.ai', 'acme')]));

    expect($response->getContent())->not->toContain('Interna')->not->toContain($other->id)->not->toContain('rejection');
});

it('a candidate-facing wording for every stage type', function (StageType $type, string $stage, int $step): void {
    $this->application->update(['pipeline_stage_id' => statusStageOf($this->vacancy, $type)]);

    statusPage(signedIn($this->candidate))->assertInertia(fn (Assert $page) => $page->where('applications.0.stage', $stage)->where('applications.0.step', $step));
})->with([
    [StageType::Applied, 'Recibida', 1],
    [StageType::Screening, 'En revisión', 2],
    [StageType::Interview, 'Entrevista', 3],
    [StageType::Assessment, 'Evaluación', 4],
    [StageType::Offer, 'Oferta', 5],
    [StageType::Hired, 'Contratación', 6],
]);

it('withdraw sets disposition withdrawn and writes a stage transition', function (): void {
    $this->application->update(['pipeline_stage_id' => statusStageOf($this->vacancy, StageType::Screening)]);
    $cookie = signedIn($this->candidate);

    statusPost("/empleos/acme/seguimiento/{$this->application->id}/retirar", $cookie)->assertRedirect('/empleos/acme/seguimiento');

    $application = $this->application->fresh();
    expect($application?->disposition)->toBe(Disposition::Withdrawn)
        ->and($application?->disposed_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($application?->disposed_by_user_id)->toBeNull()
        ->and(StageTransition::query()->withoutGlobalScopes()->sole()->only(['vacancy_id', 'application_id', 'event', 'from_type', 'to_type', 'from_stage_id', 'to_stage_id', 'source_id', 'actor_key']))->toBe([
            'vacancy_id' => $this->vacancy->id, 'application_id' => $this->application->id, 'event' => TransitionEvent::Withdrawn, 'from_type' => StageType::Screening,
            'to_type' => StageType::Screening, 'from_stage_id' => $this->application->pipeline_stage_id, 'to_stage_id' => $this->application->pipeline_stage_id,
            'source_id' => $this->application->source_id, 'actor_key' => 'candidate',
        ]);

    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('applications.0.state', 'withdrawn')->where('applications.0.withdrawUrl', null)
        ->where('applications.0.message', 'Retiró su postulación el 27 de noviembre de 2026.'));

    // Once is enough: a second try changes nothing.
    statusPost("/empleos/acme/seguimiento/{$this->application->id}/retirar", $cookie)->assertNotFound();
    expect(StageTransition::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('the action withdraws once and says so; a second time it says nothing changed', function (): void {
    $withdraw = resolve(WithdrawApplication::class);

    expect($withdraw->handle($this->application))->toBeTrue()
        ->and($withdraw->handle($this->application))->toBeFalse()
        ->and(StageTransition::query()->count())->toBe(1);
});

it('withdraws only an application of the cookie\'s candidate, with the cookie and from this site', function (): void {
    $cookie = signedIn($this->candidate);
    $someoneElse = Application::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id]);

    statusPost("/empleos/acme/seguimiento/{$someoneElse->id}/retirar", $cookie)->assertNotFound();
    $beta = Tenant::factory()->create(['slug' => 'beta']);
    $foreign = Application::factory()->create(['tenant_id' => $beta->id]);
    workIn($this->tenant);
    statusPost("/empleos/acme/seguimiento/{$foreign->id}/retirar", $cookie)->assertNotFound();
    statusPost("/empleos/acme/seguimiento/{$this->application->id}/retirar", null)->assertRedirect('/empleos/acme/seguimiento');
    statusPost("/empleos/acme/seguimiento/{$this->application->id}/retirar", $cookie, site: 'cross-site')->assertForbidden();

    expect(Application::query()->withoutGlobalScopes()->where('disposition', Disposition::Withdrawn)->count())->toBe(0);
});

it('logs every step by ids, never the email nor the link', function (): void {
    $lines = [];
    Event::listen(MessageLogged::class, function (MessageLogged $event) use (&$lines): void {
        $lines[] = [$event->message, $event->context];
    });

    $url = resolve(CandidateLinks::class)->issue($this->candidate);
    $cookie = (string) accessCookie(openLink($url))->getValue();
    statusPost("/empleos/acme/seguimiento/{$this->application->id}/retirar", $cookie);
    statusPost('/empleos/acme/seguimiento/datos', $cookie);
    statusPost('/empleos/acme/seguimiento/ia', $cookie);
    test()->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'rogelio@example.com'], ['Sec-Fetch-Site' => 'same-origin']);
    test()->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'nadie@example.com'], ['Sec-Fetch-Site' => 'same-origin']);

    $recruitment = array_values(array_filter($lines, fn (array $line): bool => str_starts_with($line[0], 'recruitment.')));
    $request = DataRequest::query()->withoutGlobalScopes()->sole();
    $candidate = ['candidate_id' => $this->candidate->id];

    expect($recruitment)->toBe([
        ['recruitment.candidate_link_issued', $candidate],
        ['recruitment.candidate_link_used', $candidate],
        ['recruitment.application_withdrawn', ['application_id' => $this->application->id, 'vacancy_id' => $this->vacancy->id]],
        ['recruitment.data_request_filed', ['data_request_id' => $request->id, 'candidate_id' => $this->candidate->id, 'type' => 'access']],
        ['recruitment.ai_opposed', $candidate],
        ['recruitment.candidate_link_issued', $candidate],
        ['recruitment.candidate_link_requested', ['matched' => true]],
        ['recruitment.candidate_link_requested', ['matched' => false]],
    ]);

    $token = basename(pathOf($url));
    $logged = json_encode($lines, JSON_THROW_ON_ERROR);
    expect($logged)->not->toContain('rogelio')->not->toContain('nadie@')->not->toContain($token)->not->toContain(hash('sha256', $token))->not->toContain($cookie);
});

it('data request starts the legal clock', function (): void {
    $owner = memberOf($this->tenant, TenantRole::Owner);
    // A viewer does not attend the privacy of candidates: only the owner is told.
    memberOf($this->tenant, TenantRole::Viewer);
    config(['recruitment.data_request_days' => 20]);
    $cookie = signedIn($this->candidate);

    statusPost('/empleos/acme/seguimiento/datos', $cookie)->assertRedirect('/empleos/acme/seguimiento');

    $request = DataRequest::query()->withoutGlobalScopes()->sole();
    expect($request->only(['tenant_id', 'candidate_id', 'type', 'status']))->toBe(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Access, 'status' => 'open'])
        ->and($request->received_at->toIso8601String())->toBe(now()->toIso8601String())
        ->and($request->due_on->toDateString())->toBe('2026-12-17');

    Notification::assertSentOnDemandTimes(DataRequestReceived::class, 1);
    Notification::assertSentOnDemand(DataRequestReceived::class, function (DataRequestReceived $mail, array $channels, AnonymousNotifiable $to) use ($owner): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === $owner->email
            && $message->subject === 'Un candidato pidió sus datos'
            && str_contains(implode(' ', $message->introLines), 'Tienes hasta el 17 de diciembre de 2026 para responder.')
            && $message->actionText === 'Atender en Privacidad' && $message->actionUrl === route('tenant.recruitment.privacy.index', 'acme')
            && ! str_contains(implode(' ', $message->introLines), 'Rogelio');
    });

    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('dataRequests.access', ['receivedOn' => '27 de noviembre de 2026', 'dueOn' => '17 de diciembre de 2026']));

    // An open request is not filed twice.
    statusPost('/empleos/acme/seguimiento/datos', $cookie)->assertRedirect('/empleos/acme/seguimiento');
    expect(DataRequest::query()->withoutGlobalScopes()->count())->toBe(1);
    Notification::assertSentOnDemandTimes(DataRequestReceived::class, 1);
});

it('a candidate asks to correct, erase or oppose the use of their data, in their words where it takes them, and the legal clock starts', function (string $type, ?string $details, string $subject, string $line): void {
    $owner = memberOf($this->tenant, TenantRole::Owner);
    $cookie = signedIn($this->candidate);
    Log::spy();

    statusPost('/empleos/acme/seguimiento/datos', $cookie, ['type' => $type, 'details' => $details])->assertRedirect('/empleos/acme/seguimiento')->assertSessionHasNoErrors();

    $request = DataRequest::query()->withoutGlobalScopes()->sole();
    expect($request->type->value)->toBe($type)->and($request->details)->toBe($details)
        ->and($request->due_on->toDateString())->toBe('2026-12-17');

    if ($details !== null) {
        expect(DB::table('data_requests')->value('details'))->not->toContain(mb_substr($details, 0, 12));
    }

    Log::shouldHaveReceived('info')->with('recruitment.data_request_filed', ['data_request_id' => $request->id, 'candidate_id' => $this->candidate->id, 'type' => $type])->once();
    Notification::assertSentOnDemand(DataRequestReceived::class, function (DataRequestReceived $mail, array $channels, AnonymousNotifiable $to) use ($owner, $subject, $line): bool {
        $message = $mail->toMail($to);

        return $to->routes['mail'] === $owner->email && $message->subject === $subject && $message->introLines[0] === $line;
    });
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where("dataRequests.{$type}", ['receivedOn' => '27 de noviembre de 2026', 'dueOn' => '17 de diciembre de 2026']));
})->with([
    'rectification' => ['rectification', 'Mi teléfono cambió: ahora es 81 2345 6789.', 'Un candidato pidió corregir sus datos', 'Un candidato pidió corregir sus datos personales desde su enlace de seguimiento.'],
    'cancellation' => ['cancellation', null, 'Un candidato pidió borrar sus datos', 'Un candidato pidió que borren sus datos personales desde su enlace de seguimiento.'],
    'opposition' => ['opposition', 'No quiero que usen mis datos para otras vacantes.', 'Un candidato se opuso al uso de sus datos', 'Un candidato se opuso al uso de sus datos personales desde su enlace de seguimiento.'],
]);

it('asks what to correct or what they oppose, up to 500 characters, and nothing for an erasure', function (array $data, ?string $error): void {
    // The page sends these in the background: no session keeps errors here, so they come back as JSON.
    $response = test()->withCredentials()->withUnencryptedCookie('candidate_access', signedIn($this->candidate))->postJson('/empleos/acme/seguimiento/datos', $data, ['Sec-Fetch-Site' => 'same-origin']);

    $error === null ? $response->assertCreated()->assertExactJson(['filed' => true]) : $response->assertUnprocessable()->assertJsonValidationErrors([$error]);
    expect(DataRequest::query()->withoutGlobalScopes()->count())->toBe($error === null ? 1 : 0);
})->with([
    'rectification without text' => [['type' => 'rectification', 'details' => '   '], 'details'],
    'opposition without text' => [['type' => 'opposition'], 'details'],
    'exactly 500' => [['type' => 'rectification', 'details' => str_repeat('a', 500)], null],
    '501' => [['type' => 'rectification', 'details' => str_repeat('a', 501)], 'details'],
    'unknown kind' => [['type' => 'erase-everything'], 'type'],
    'erasure with text keeps none' => [['type' => 'cancellation', 'details' => 'Bórrenlo todo'], null],
]);

it('tells the candidate in their words what is missing', function (array $data, array $errors): void {
    test()->withCredentials()->withUnencryptedCookie('candidate_access', signedIn($this->candidate))
        ->postJson('/empleos/acme/seguimiento/datos', $data, ['Sec-Fetch-Site' => 'same-origin'])->assertJsonValidationErrors($errors);
})->with([
    'what to correct' => [['type' => 'rectification'], ['details' => 'Escriba qué dato hay que corregir.']],
    'what they oppose' => [['type' => 'opposition'], ['details' => 'Escriba a qué uso de sus datos se opone.']],
    'too long' => [['type' => 'opposition', 'details' => str_repeat('a', 501)], ['details' => 'Escriba hasta 500 caracteres.']],
    'an unknown kind' => [['type' => 'erase-everything'], ['type' => 'Elija qué quiere pedir.']],
]);

it('says the request was not kept, and how to come back, when the access of the page is over', function (string $over): void {
    $cookie = signedIn($this->candidate);

    match ($over) {
        'expired' => $this->travel(config()->integer('recruitment.candidate_link.cookie_minutes'))->minutes(),
        'blocked' => $this->candidate->update(['blocked_at' => now()]),
        'forged' => $cookie .= 'x',
    };

    test()->withCredentials()->withUnencryptedCookie('candidate_access', $cookie)
        ->postJson('/empleos/acme/seguimiento/datos', ['type' => 'rectification', 'details' => 'Mi celular es otro'], ['Sec-Fetch-Site' => 'same-origin'])
        ->assertUnprocessable()
        ->assertJsonMissingPath('filed')
        ->assertJsonPath('message', 'No guardamos su solicitud: su acceso a esta página venció. Vuelva a entrar con su enlace o pida uno nuevo.')
        ->assertJsonValidationErrors(['details' => 'No guardamos su solicitud: su acceso a esta página venció. Vuelva a entrar con su enlace o pida uno nuevo.'])
        ->assertHeader('Cache-Control', 'no-store, private');

    expect(DataRequest::query()->exists())->toBeFalse();
})->with(['expired', 'blocked', 'forged']);

it('keeps nothing of what a candidate wrote with an erasure', function (): void {
    statusPost('/empleos/acme/seguimiento/datos', signedIn($this->candidate), ['type' => 'cancellation', 'details' => 'Bórrenlo todo']);

    expect(DataRequest::query()->withoutGlobalScopes()->sole()->details)->toBeNull();
});

it('the candidate still sees their request while its answer has not reached them', function (): void {
    $request = resolve(FileDataRequest::class)->handle($this->candidate);
    $request->update(['status' => 'answered', 'answered_at' => now()]);
    $cookie = signedIn($this->candidate);

    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('dataRequests.access.dueOn', '17 de diciembre de 2026'));

    $request->update(['delivered_at' => now()]);
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('dataRequests.access', null));
});

it('the database keeps one open request of a kind per candidate', function (): void {
    DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Access, 'status' => 'open']);

    // An answered one, or another kind, does not count.
    DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Access, 'status' => 'answered', 'answered_at' => now()]);
    DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Cancellation, 'status' => 'open']);

    expect(fn () => DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Access, 'status' => 'open']))
        ->toThrow(Illuminate\Database\UniqueConstraintViolationException::class);
});

it('a request filed while another is open is that request, told once', function (): void {
    memberOf($this->tenant, TenantRole::Owner);
    // The other tap's row landed first (the unique index decides the race; a test inside a transaction cannot run two).
    $other = DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'type' => DataRequestType::Access, 'status' => 'open']);

    $filed = resolve(FileDataRequest::class)->handle($this->candidate);

    expect($filed->id)->toBe($other->id)
        ->and(DataRequest::query()->withoutGlobalScopes()->count())->toBe(1);
    Notification::assertNothingSent();
});

it('the legal clock counts from the day in Mexico, not in UTC', function (): void {
    // 03:00 UTC of the 28th is still the 27th in Mexico City.
    $this->travelTo('2026-11-28 03:00:00');
    resolve(FileDataRequest::class)->handle($this->candidate);

    expect(DataRequest::query()->withoutGlobalScopes()->sole()->due_on->toDateString())->toBe('2026-12-17');
});

it('opposing AI blocks assessments for that candidate', function (): void {
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'notice_version' => 1, 'given_at' => now()->subDay()]);
    $cookie = signedIn($this->candidate);
    expect($this->candidate->opposesAi())->toBeFalse();

    statusPost('/empleos/acme/seguimiento/ia', $cookie)->assertRedirect('/empleos/acme/seguimiento');

    expect($this->candidate->opposesAi())->toBeTrue()
        ->and(CandidateConsent::query()->withoutGlobalScopes()->sole()->revoked_at?->toIso8601String())->toBe(now()->toIso8601String());
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('opposesAi', true));

    // Opposing again adds nothing.
    statusPost('/empleos/acme/seguimiento/ia', $cookie);
    expect(CandidateConsent::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('renews the talent pool from the link: a new consent of the current notice, and its clock starts again', function (): void {
    App\Modules\Recruitment\Models\RecruitmentSetting::query()->update(['privacy_notice_version' => 3]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonths(23)]);
    $cookie = signedIn($this->candidate);
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('talentPool', ['until' => '27 de diciembre de 2026', 'renewUrl' => route('careers.status.pool', 'acme'), 'leaveUrl' => route('careers.status.pool.leave', 'acme'), 'erasesAtEnd' => false]));

    statusPost('/empleos/acme/seguimiento/bolsa', $cookie)->assertRedirect('/empleos/acme/seguimiento');

    $renewal = CandidateConsent::query()->withoutGlobalScopes()->latest('given_at')->first();
    expect(CandidateConsent::query()->withoutGlobalScopes()->count())->toBe(2)
        ->and($renewal?->only(['purpose', 'notice_version', 'revoked_at', 'renewal_reminded_at']))->toBe(['purpose' => ConsentPurpose::TalentPool, 'notice_version' => 3, 'revoked_at' => null, 'renewal_reminded_at' => null])
        ->and($renewal?->given_at->toIso8601String())->toBe(now()->toIso8601String());
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('talentPool.until', '27 de noviembre de 2028'));
});

it('leaves the talent pool from the link at once: the data goes back to the company\'s period and the page says since when', function (): void {
    $setting = App\Modules\Recruitment\Models\RecruitmentSetting::query()->firstOrFail();
    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()->subMonths(22)]);
    foreach ([23, 1] as $months) {
        CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonths($months)]);
    }
    $duplicate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'possible_duplicate' => true]);
    $duplicatePool = CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $duplicate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonth()]);
    $retention = resolve(App\Modules\Recruitment\Support\Retention::class);
    expect($retention->expired($setting)->whereKey($this->candidate->id)->exists())->toBeFalse();
    $cookie = signedIn($this->candidate);
    Log::spy();

    statusPost('/empleos/acme/seguimiento/bolsa/salir', $cookie)->assertRedirect('/empleos/acme/seguimiento');

    expect(CandidateConsent::query()->withoutGlobalScopes()->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(CandidateConsent::query()->withoutGlobalScopes()->where('candidate_id', $this->candidate->id)->where('purpose', ConsentPurpose::TalentPool)->pluck('revoked_at')->map->toIso8601String()->unique()->all())->toBe([now()->toIso8601String()])
        ->and($retention->expired($setting)->whereKey($this->candidate->id)->exists())->toBeTrue();
    expect(App\Models\AuditEntry::query()->where('event', 'recruitment.talent_pool_left')->sole()->only(['tenant_id', 'subject_id', 'metadata']))
        ->toBe(['tenant_id' => $this->tenant->id, 'subject_id' => $this->candidate->id, 'metadata' => []]);
    Log::shouldHaveReceived('info')->with('recruitment.talent_pool_left', ['candidate_id' => $this->candidate->id])->once();
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('talentPool', null)->where('talentPoolLeftOn', '27 de noviembre de 2026'));

    // Every ficha of their email leaves it: a second application RH has not merged is the same person.
    expect(CandidateConsent::query()->withoutGlobalScopes()->whereKey($duplicatePool->id)->value('revoked_at'))->not->toBeNull();

    // Leaving again changes nothing and records nothing more.
    statusPost('/empleos/acme/seguimiento/bolsa/salir', $cookie)->assertRedirect('/empleos/acme/seguimiento');
    expect(App\Models\AuditEntry::query()->where('event', 'recruitment.talent_pool_left')->count())->toBe(1);
});

it('says nothing of leaving the talent pool to whom never joined it, and leaves nobody without their link', function (): void {
    $cookie = signedIn($this->candidate);
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('talentPoolLeftOn', null));

    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonth()]);
    statusPost('/empleos/acme/seguimiento/bolsa/salir', null)->assertRedirect('/empleos/acme/seguimiento');
    statusPost('/empleos/acme/seguimiento/bolsa/salir', $cookie, [], 'cross-site')->assertForbidden();

    expect(CandidateConsent::query()->withoutGlobalScopes()->whereNull('revoked_at')->count())->toBe(1);
});

it('says the data is erased when the talent pool ends only when the pool is what keeps it', function (): void {
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonths(23)]);
    $cookie = signedIn($this->candidate);
    $erases = fn (): TestResponse => statusPage($cookie);

    // In a process: the retention does not run on them.
    $erases()->assertInertia(fn (Assert $page) => $page->where('talentPool.erasesAtEnd', false));

    // Their process ended long ago: the talent pool is what keeps the data.
    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()->subMonths(22)]);
    $erases()->assertInertia(fn (Assert $page) => $page->where('talentPool.erasesAtEnd', true));

    // It ended last month: the company's period runs past the talent pool.
    $this->application->update(['disposed_at' => now()->subMonth()]);
    $erases()->assertInertia(fn (Assert $page) => $page->where('talentPool.erasesAtEnd', false));
});

it('offers no renewal to whom never joined the talent pool or revoked it, and renews nothing for them', function (string $case): void {
    if ($case === 'revoked') {
        CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subYear(), 'revoked_at' => now()->subMonth()]);
    }

    $cookie = signedIn($this->candidate);
    statusPage($cookie)->assertInertia(fn (Assert $page) => $page->where('talentPool', null));
    statusPost('/empleos/acme/seguimiento/bolsa', $cookie)->assertRedirect('/empleos/acme/seguimiento');
    statusPost('/empleos/acme/seguimiento/bolsa', null)->assertRedirect('/empleos/acme/seguimiento');

    expect(CandidateConsent::query()->withoutGlobalScopes()->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at')->count())->toBe(0);
})->with(['never', 'revoked']);

it('renews only from this site', function (): void {
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now()->subMonths(23)]);

    statusPost('/empleos/acme/seguimiento/bolsa', signedIn($this->candidate), site: 'cross-site')->assertForbidden();

    expect(CandidateConsent::query()->withoutGlobalScopes()->count())->toBe(1);
});

it('a candidate who never saw the AI notice opposes with a revoked notice of the current version', function (): void {
    resolve(OpposeAi::class)->handle($this->candidate);

    $consent = CandidateConsent::query()->withoutGlobalScopes()->sole();
    expect($consent->purpose)->toBe(ConsentPurpose::AiAssessmentNotice)
        ->and($consent->notice_version)->toBe(1)
        ->and($consent->revoked_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($this->candidate->opposesAi())->toBeTrue();
});

it('opposes the AI only when the latest notice was revoked', function (): void {
    $notice = fn (CarbonImmutable $given, ?CarbonImmutable $revoked): CandidateConsent => CandidateConsent::factory()->create([
        'tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'given_at' => $given, 'revoked_at' => $revoked,
    ]);

    expect($this->candidate->opposesAi())->toBeFalse();

    $notice(now()->subDays(3), now()->subDays(3));
    expect($this->candidate->opposesAi())->toBeTrue();

    // A later application that let the AI be.
    $notice(now()->subDay(), null);
    expect($this->candidate->opposesAi())->toBeFalse();

    // Other purposes and other candidates do not count.
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::TalentPool, 'given_at' => now(), 'revoked_at' => now()]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'purpose' => ConsentPurpose::AiAssessmentNotice, 'given_at' => now(), 'revoked_at' => now()]);
    expect($this->candidate->opposesAi())->toBeFalse();
});

it('the email of a new application carries a working personal link', function (): void {
    ApplicationReceivedJob::dispatch($this->tenant->id, $this->application->id);

    $url = null;
    Notification::assertSentOnDemand(ApplicationReceived::class, function (ApplicationReceived $mail, array $channels, AnonymousNotifiable $to) use (&$url): bool {
        $url = $mail->toMail($to)->actionUrl;

        return $to->routes['mail'] === 'rogelio@example.com' && $mail->toMail($to)->actionText === 'Ver mi postulación';
    });

    expect($url)->toBeString()->toStartWith(route('careers.status.show', 'acme').'/');
    statusPage((string) accessCookie(openLink((string) $url))->getValue())->assertOk()->assertInertia(fn (Assert $page) => $page->where('applications.0.id', $this->application->id));
});

it('request a new link by email is throttled and does not reveal whether the email exists', function (): void {
    $ask = fn (string $email, string $address = '198.51.100.7'): TestResponse => test()->withServerVariables(['REMOTE_ADDR' => $address])
        ->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => $email], ['Sec-Fetch-Site' => 'same-origin']);

    $known = $ask(' Rogelio@Example.com ')->assertAccepted()->assertHeader('Cache-Control', 'no-store, private');
    $unknown = $ask('nadie@example.com')->assertAccepted();
    expect($unknown->getContent())->toBe($known->getContent());

    Notification::assertSentOnDemandTimes(CandidateLink::class, 1);
    $url = null;
    Notification::assertSentOnDemand(CandidateLink::class, function (CandidateLink $mail, array $channels, AnonymousNotifiable $to) use (&$url): bool {
        $message = $mail->toMail($to);
        $url = $message->actionUrl;

        return $to->routes['mail'] === 'rogelio@example.com' && $message->viewData['formal'] === true && $message->viewData['company']->tradeName === 'Acme Industrial';
    });
    openLink((string) $url)->assertRedirect('/empleos/acme/seguimiento');

    // Per email, whatever the address: five an hour.
    foreach (range(2, 5) as $try) {
        $ask('rogelio@example.com', "203.0.113.{$try}")->assertAccepted();
    }
    $ask('rogelio@example.com', '203.0.113.99')->assertTooManyRequests();

    // Per address, whatever the email: ten an hour.
    foreach (range(1, 10) as $try) {
        $ask("persona{$try}@example.com", '192.0.2.50')->assertAccepted();
    }
    $ask('otra@example.com', '192.0.2.50')->assertTooManyRequests();

    $ask('no es un correo', '192.0.2.77')->assertUnprocessable()->assertJsonValidationErrors(['email' => 'Escriba un correo válido.']);
    $ask('rogelio@example.com', '192.0.2.78')->assertTooManyRequests();
    test()->withServerVariables(['REMOTE_ADDR' => '192.0.2.79'])->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'x@example.com'], ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();
});

it('a new link reaches each candidate of the email still in force, so a second application not yet merged can be followed too', function (): void {
    $june = statusVacancy($this->tenant, 'supervisor', 'Supervisor de turno');
    $duplicate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rogelio Cantú', 'email' => 'rogelio@example.com', 'possible_duplicate' => true]);
    $offered = Application::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $duplicate->id, 'vacancy_id' => $june->id]);
    Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'possible_duplicate' => true, 'blocked_at' => now()]);

    test()->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'rogelio@example.com'], ['Sec-Fetch-Site' => 'same-origin'])->assertAccepted();

    $urls = [];
    Notification::assertSentOnDemandTimes(CandidateLink::class, 2);
    Notification::assertSentOnDemand(CandidateLink::class, function (CandidateLink $mail, array $channels, AnonymousNotifiable $to) use (&$urls): bool {
        $urls[] = $mail->toMail($to)->actionUrl;

        return true;
    });
    $seen = array_map(fn (string $url): string => statusPage((string) accessCookie(openLink($url))->getValue())->viewData('page')['props']['applications'][0]['id'], $urls);

    expect($seen)->toEqualCanonicalizing([$this->application->id, $offered->id]);
});

it('sends at most five links for one email, to its newest candidates', function (): void {
    $this->candidate->forceFill(['created_at' => '2026-11-20 19:00:00'])->save();

    foreach (range(1, 5) as $day) {
        $this->travelTo("2026-11-2{$day} 19:00:00");
        Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'possible_duplicate' => true]);
    }

    test()->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'rogelio@example.com'], ['Sec-Fetch-Site' => 'same-origin'])->assertAccepted();

    Notification::assertSentOnDemandTimes(CandidateLink::class, 5);
    expect(CandidateAccessToken::query()->withoutGlobalScopes()->where('candidate_id', $this->candidate->id)->exists())->toBeFalse();
});

it('a blocked candidate gets no link', function (): void {
    $this->candidate->update(['blocked_at' => now()]);

    test()->postJson('/empleos/acme/seguimiento/nuevo-enlace', ['email' => 'rogelio@example.com'], ['Sec-Fetch-Site' => 'same-origin'])->assertAccepted();

    Notification::assertNothingSent();
});

it('the status page names nobody but the candidate and keeps none of their contact', function (): void {
    statusPage(signedIn($this->candidate))->assertOk()->assertInertia(fn (Assert $page) => $page->missing('email')->missing('candidate'))
        ->assertDontSee('rogelio@example.com');
});
