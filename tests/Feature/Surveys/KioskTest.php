<?php

declare(strict_types=1);

use App\Http\Impersonation;
use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Surveys\Actions\StartKiosk;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Http\Controllers\KioskController;
use App\Modules\Surveys\Http\Middleware\ResolveKioskTenant;
use App\Modules\Surveys\Http\Requests\StartKioskRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\Kiosk\KioskPass;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(StartKiosk::class, KioskController::class, KioskPass::class, ResolveKioskTenant::class, StartKioskRequest::class);

/*
 * Modo tableta: whoever manages an open-link application opens it on a company tablet. Doing so signs them out of the panel
 * on that device and leaves only a cookie that answers that one application while it takes answers.
 */

/** An open-link application of `$tenant` made by `$creator`, open from 2027-03-01 to 2027-03-08. */
function kioskApplication(Tenant $tenant, User $creator, array $overrides = []): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'name' => 'Satisfacción de capacitación', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition('anonymous-training')]);

    return Application::factory()->open()->openLink()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        ...$overrides,
    ]);
}

function startKiosk(Application $application): TestResponse
{
    $tenant = Tenant::query()->findOrFail($application->tenant_id);

    return test()->post(route('tenant.surveys.applications.kiosk', [$tenant, $application->survey_id, $application->id]));
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
});

describe('starting it', function (): void {
    it('signs the person out of the panel, leaves the cookie of this application only, and audits it', function (): void {
        Log::spy();
        $application = kioskApplication($this->tenant, $this->owner);

        $response = $this->actingAs($this->owner)->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $application->id]));

        $response->assertRedirect(route('surveys.kiosk.show', [$this->tenant->slug, $application->id]));
        $cookie = collect($response->headers->getCookies())->firstOrFail(fn ($cookie): bool => $cookie->getName() === KioskPass::COOKIE);
        expect($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getPath())->toBe('/s/k')
            ->and($cookie->getSameSite())->toBe('strict')
            ->and(json_decode($response->getCookie(KioskPass::COOKIE)?->getValue() ?? '', true))->toBe(['tenant_id' => $this->tenant->id, 'application_id' => $application->id])
            ->and(Auth::guard('web')->check())->toBeFalse();
        $entry = AuditEntry::query()->where('event', 'surveys.kiosk_started')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($this->owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $application->survey_id]);
        Log::shouldHaveReceived('info')->with('surveys.kiosk_started', ['survey_id' => $application->survey_id, 'application_id' => $application->id])->once();

        Auth::forgetGuards();
        // Signed out, the panel sends the tablet to the company's own sign-in, never back into the panel.
        $this->get('/admin/'.$this->tenant->slug)->assertRedirect(route('company.login', $this->tenant->slug));
    });

    it('ends the session on the device: nothing it held stays, its token is new, and the tablet keeps its pass 365 days', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $this->withSession(['panel.marker' => 'del-panel'])->actingAs($this->owner);
        $token = session()->token();

        $response = startKiosk($application);

        expect(session()->has('panel.marker'))->toBeFalse()
            ->and(session()->token())->not->toBe($token)
            ->and(collect($response->headers->getCookies())->firstOrFail(fn ($cookie): bool => $cookie->getName() === KioskPass::COOKIE)->getExpiresTime())
            ->toBe(now()->addDays(365)->getTimestamp());
    });

    it('forgets the key of the browser history, so «Atrás» on the tablet never shows the panel; the tablet keeps none', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $this->actingAs($this->owner);
        startKiosk($application);

        $page = onTablet($application)->get(tabletUrl($application))->viewData('page');

        expect($page['clearHistory'] ?? false)->toBeTrue()
            ->and($page)->not->toHaveKey('encryptHistory');
    });

    it('sends its cookie only over https where the session does, never to a script, never from another site', function (bool $secure): void {
        config(['session.secure' => $secure]);
        $application = kioskApplication($this->tenant, $this->owner);
        $this->actingAs($this->owner);

        $cookie = collect(startKiosk($application)->headers->getCookies())->firstOrFail(fn ($cookie): bool => $cookie->getName() === KioskPass::COOKIE);

        expect($cookie->isSecure())->toBe($secure)
            ->and($cookie->isHttpOnly())->toBeTrue()
            ->and($cookie->getSameSite())->toBe('strict');
    })->with(['https, as in production' => true, 'http, as in local' => false]);

    it('forgets «recordarme»: the old cookie no longer signs in', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $this->owner->forceFill(['remember_token' => 'recuerdo-de-la-tableta'])->save();
        $recaller = Auth::guard('web')->getRecallerName();
        $remembered = $this->owner->id.'|recuerdo-de-la-tableta|'.$this->owner->getAuthPassword();

        $this->withCookie($recaller, $remembered)->actingAs($this->owner)->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $application->id]))
            ->assertCookieExpired($recaller);

        expect($this->owner->refresh()->remember_token)->not->toBe('recuerdo-de-la-tableta');
        Auth::forgetGuards();
        $this->withCookie($recaller, $remembered)->get('/admin/'.$this->tenant->slug)->assertRedirect(route('company.login', $this->tenant->slug));
    });

    it('opens a scheduled application from 00:00 of its first day in Mexico', function (): void {
        $application = kioskApplication($this->tenant, $this->owner, ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04']);
        $this->travelTo(CarbonImmutable::parse('2027-03-04 06:00:00', 'UTC'));

        $this->actingAs($this->owner);
        startKiosk($application)->assertRedirect(route('surveys.kiosk.show', [$this->tenant->slug, $application->id]));
    });

    it('refuses what takes no answers by open link now, and keeps the person signed in with no cookie', function (array $overrides, string $utc): void {
        $application = kioskApplication($this->tenant, $this->owner, $overrides);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        $this->actingAs($this->owner);
        $response = startKiosk($application)->assertSessionHasErrors(['kiosk' => StartKiosk::NOT_AVAILABLE]);

        expect($response->getCookie(KioskPass::COOKIE))->toBeNull()
            ->and(Auth::guard('web')->id())->toBe($this->owner->id)
            ->and(AuditEntry::query()->where('event', 'surveys.kiosk_started')->count())->toBe(0);
    })->with([
        'by roster' => [['entry' => EntryChannel::Roster], '2027-03-02 03:00:00'],
        'closed' => [['status' => ApplicationStatus::Closed], '2027-03-02 03:00:00'],
        'a draft' => [['status' => ApplicationStatus::Draft], '2027-03-02 03:00:00'],
        'scheduled, the day before it opens in Mexico' => [['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04'], '2027-03-04 05:59:59'],
        'at 00:00 after its last day in Mexico' => [[], '2027-03-09 06:00:00'],
    ]);

    // Without the module nobody manages its surveys any more (the action refuses them first): a blocked company keeps its
    // people's permissions, and the gate refuses it.
    it('refuses while the company is blocked', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $this->tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]);
        workIn($this->tenant->refresh());

        expect(fn () => resolve(StartKiosk::class)->handle($application, $this->owner))->toThrow(Illuminate\Validation\ValidationException::class);
    });

    it('answers 403 to whoever sees the survey but does not manage it, and keeps them signed in', function (): void {
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        $application = kioskApplication($this->tenant, $viewer);

        $this->actingAs($viewer);
        $response = startKiosk($application)->assertForbidden();

        expect($response->getCookie(KioskPass::COOKIE))->toBeNull()
            ->and(Auth::guard('web')->id())->toBe($viewer->id);
    });

    it('refuses in the action whoever does not manage the survey', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $application = kioskApplication($this->tenant, $this->owner);
        workIn($this->tenant);

        expect(fn () => resolve(StartKiosk::class)->handle($application, $hr))->toThrow(Illuminate\Auth\Access\AuthorizationException::class);
    });

    it('answers 403 while someone impersonates the owner, and leaves the staff member signed in', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        $response = $this->withSession([Impersonation::SESSION_KEY => superadmin()->id, Impersonation::IMPERSONATED_KEY => $this->owner->id])
            ->actingAs($this->owner)
            ->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $application->id]))
            ->assertForbidden();

        expect($response->getCookie(KioskPass::COOKIE))->toBeNull()
            ->and(Auth::guard('web')->id())->toBe($this->owner->id)
            ->and(AuditEntry::query()->where('event', 'surveys.kiosk_started')->count())->toBe(0);
    });

    it('answers 403 to a session that signed in with single sign-on, whose provider would let the next person back in', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        $response = $this->withSession(['sso.user_id' => $this->owner->id, 'sso.tenants' => [$this->tenant->id]])
            ->actingAs($this->owner)
            ->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $application->id]))
            ->assertForbidden();

        expect($response->getCookie(KioskPass::COOKIE))->toBeNull()
            ->and(Auth::guard('web')->id())->toBe($this->owner->id)
            ->and(AuditEntry::query()->where('event', 'surveys.kiosk_started')->count())->toBe(0);
    });

    it('opens it for a password session that holds the single sign-on mark of someone else', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        $this->withSession(['sso.user_id' => $this->owner->id + 1000, 'sso.tenants' => [$this->tenant->id]])
            ->actingAs($this->owner)
            ->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $application->id]))
            ->assertRedirect(route('surveys.kiosk.show', [$this->tenant->slug, $application->id]));
    });

    it('answers 404 for an application of another survey or another company', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $other = kioskApplication($this->tenant, $this->owner);

        $this->actingAs($this->owner)
            ->post(route('tenant.surveys.applications.kiosk', [$this->tenant, $application->survey_id, $other->id]))
            ->assertNotFound();
    });
});

/** A tablet that holds the pass of `$application` (or of what `$pass` names) opening `$route` of `$application`. */
function onTablet(Application $application, ?KioskPass $pass = null): mixed
{
    return test()->withCookie(KioskPass::COOKIE, ($pass ?? new KioskPass($application->tenant_id, $application->id))->value());
}

function tabletUrl(Application $application): string
{
    return route('surveys.kiosk.show', [Tenant::query()->findOrFail($application->tenant_id)->slug, $application->id]);
}

describe('the tablet', function (): void {
    it('tells the page it is no personal link: the tablet keeps nothing and nothing resends by itself', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        onTablet($application)->get(tabletUrl($application))->assertInertia(fn (Assert $page) => $page->where('personal', false));
    });

    it('shows the survey of its application, with no account and nothing kept by the browser', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        $response = onTablet($application)->get(tabletUrl($application))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('surveys/kiosk')
            ->where('state', 'answering')
            ->where('title', 'Satisfacción de capacitación')
            ->where('definition', validSurveyDefinition('anonymous-training'))
            ->where('askName', false)
            ->where('submitUrl', tabletUrl($application))
            ->where('resetSeconds', 5));

        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
    });

    it('leads nowhere without its pass, or with the pass of another application or company', function (Closure $pass): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $elsewhere = surveysCompany();

        $tablet = $pass($application, kioskApplication($this->tenant, $this->owner), kioskApplication($elsewhere, ownerOf($elsewhere)));

        $tablet->get(tabletUrl($application))->assertNotFound();
        $tablet->post(tabletUrl($application), ['answers' => []])->assertNotFound();
    })->with([
        'no pass' => [fn (): mixed => test()],
        'another application' => [fn (Application $mine, Application $other): mixed => onTablet($other)],
        'the same application under another company' => [fn (Application $mine, Application $other, Application $foreign): mixed => onTablet($mine, new KioskPass($foreign->tenant_id, $mine->id))],
        'not a pass' => [fn (Application $mine): mixed => test()->withCookie(KioskPass::COOKIE, '{"tenant_id": 1}')],
        'unencrypted' => [fn (Application $mine): mixed => test()->withUnencryptedCookie(KioskPass::COOKIE, (new KioskPass($mine->tenant_id, $mine->id))->value())],
    ]);

    it('leads nowhere for an application by roster, even with its pass', function (): void {
        $application = kioskApplication($this->tenant, $this->owner, ['entry' => EntryChannel::Roster]);

        onTablet($application)->get(tabletUrl($application))->assertNotFound();
        onTablet($application)->post(tabletUrl($application), ['answers' => []])->assertNotFound();
    });

    it('leads nowhere under the slug of another company, nor for an unknown or suspended one', function (Closure $slug): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $other = surveysCompany();

        onTablet($application)->get(route('surveys.kiosk.show', [$slug($other), $application->id]))->assertNotFound();
    })->with([
        'another company' => [fn (Tenant $other): string => $other->slug],
        'unknown' => [fn (): string => 'no-existe'],
        'suspended' => [function (): string {
            test()->tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]);

            return test()->tenant->slug;
        }],
    ]);

    it('reads «Cerrada» once its application closes, and at 00:00 after its last day in Mexico', function (array $overrides, string $utc): void {
        $application = kioskApplication($this->tenant, $this->owner, $overrides);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        onTablet($application)->get(tabletUrl($application))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state', 'closed')->where('definition', null));
    })->with([
        'closed by hand' => [['status' => ApplicationStatus::Closed], '2027-03-02 03:00:00'],
        'its last day ended' => [[], '2027-03-09 06:00:00'],
    ]);

    it('keeps answering when its close is extended, without touching the tablet', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        $this->travelTo(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC'));
        $application->update(['closes_on' => '2027-03-12']);

        onTablet($application)->get(tabletUrl($application))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
    });

    it('is not available while the company has no module', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($this->tenant, 'custom_surveys', 'Fin del piloto', superadmin());

        onTablet($application)->get(tabletUrl($application))->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'suspended'));
    });
});

describe('answering on the tablet', function (): void {
    it('keeps an anonymous answer, with nothing of the tablet, and thanks', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_complete' => 'no', 'q_format01' => 'Presencial', 'q_long0001' => 'ZZ-tableta-1']])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->component('surveys/kiosk')->where('state', 'thanks')->where('definition', null));

        expect(App\Modules\Surveys\Models\AnonymousResponse::query()->sole()->answers)->toEqual(['q_complete' => 'no', 'q_format01' => 'Presencial'])
            ->and(App\Modules\Surveys\Models\AnonymousComment::query()->sole()->body)->toBe('ZZ-tableta-1');
    });

    it('keeps the name an identified survey asks for', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        workIn($this->tenant);
        Survey::query()->whereKey($application->survey_id)->update(['mode' => 'identified']);
        $application->version->update(['definition' => validSurveyDefinition('identified-every-extra')]);

        onTablet($application)->get(tabletUrl($application))->assertInertia(fn (Assert $page) => $page->where('askName', true));
        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_number01' => 42, 'q_other001' => 'Ventas'], 'respondent_name' => '  Ana López '])
            ->assertInertia(fn (Assert $page) => $page->where('state', 'thanks'));
        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_number01' => 42, 'q_other001' => 'Ventas'], 'respondent_name' => ' '])
            ->assertRedirect(tabletUrl($application))->assertSessionHasErrors(['respondent_name' => 'Escriba su nombre.']);

        expect(App\Modules\Surveys\Models\IdentifiedResponse::query()->sole()->respondent_name)->toBe('Ana López');
    });

    it('sends answers that do not hold back to the same page, and keeps nothing', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_complete' => 'quizá']])
            ->assertRedirect(tabletUrl($application))->assertSessionHasErrors('answers.q_complete');

        expect(App\Modules\Surveys\Models\AnonymousResponse::query()->count())->toBe(0);
    });

    it('takes nothing once its application closed, and says so', function (): void {
        $application = kioskApplication($this->tenant, $this->owner, ['status' => ApplicationStatus::Closed]);

        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_complete' => 'no', 'q_format01' => 'Presencial']])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'closed'));

        expect(App\Modules\Surveys\Models\AnonymousResponse::query()->count())->toBe(0);
    });

    it('lets one tablet serve a whole line, and stops whoever tries more', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);

        foreach (range(1, 120) as $view) {
            onTablet($application)->get(tabletUrl($application))->assertOk();
        }

        onTablet($application)->get(tabletUrl($application))->assertTooManyRequests();
    });
});

describe('a tablet left on overnight', function (): void {
    it('sends a submission whose session expired back to the same survey, with the answers still on the tablet', function (): void {
        // CSRF is only verified outside unit tests.
        app()->detectEnvironment(fn (): string => 'local');
        $application = kioskApplication($this->tenant, $this->owner);

        onTablet($application)->post(tabletUrl($application), ['answers' => ['q_complete' => 'no', 'q_format01' => 'Presencial']], ['X-Inertia' => 'true'])
            ->assertRedirect(tabletUrl($application))
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => [
                'type' => 'info',
                'message' => 'Su sesión venció. Toque «Enviar respuestas» de nuevo.',
            ]]);

        expect(App\Modules\Surveys\Models\AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });
});

describe('too many tries on the tablet', function (): void {
    it('sends a submission over the limit back with a word in «usted»', function (): void {
        $application = kioskApplication($this->tenant, $this->owner);
        foreach (range(1, 120) as $view) {
            onTablet($application)->get(tabletUrl($application));
        }

        onTablet($application)->from(tabletUrl($application))->post(tabletUrl($application), ['answers' => []], ['X-Inertia' => 'true'])
            ->assertRedirect(tabletUrl($application))
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => ['type' => 'error', 'message' => 'Demasiados intentos. Espere un minuto y vuelva a intentarlo.']]);
    });
});
