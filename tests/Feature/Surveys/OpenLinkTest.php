<?php

declare(strict_types=1);

use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Http\Controllers\ApplicationQrController;
use App\Modules\Surveys\Http\Controllers\OpenLinkController;
use App\Modules\Surveys\Http\Middleware\NoStoreResponse;
use App\Modules\Surveys\Http\Requests\ApplicationQrRequest;
use App\Modules\Surveys\Http\Requests\SubmitOpenLinkRequest;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\QrCode;
use App\Modules\Surveys\Support\RespondPage;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(OpenLinkController::class, RespondPage::class, NoStoreResponse::class, ApplicationQrController::class, QrCode::class, SubmitOpenLinkRequest::class, ApplicationQrRequest::class);

/*
 * The open link of an application (/s/{token}) serves anyone who has it, many times, only while the application is open:
 * no account, the token is the credential, and nothing of the page is kept by the browser or sent along.
 */

const OPEN_LINK = 'Kq7Wm2Xz9Lp4Rt8Vn1Bw6Yc3Hd5Jf0Gs2Ae7UiOx';

/** An open-link application of `$tenant`, launched and open from 2027-03-01 to 2027-03-08, reached by OPEN_LINK. */
function openLinkApplication(Tenant $tenant, SurveyMode $mode = SurveyMode::Anonymous, array $overrides = []): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode, 'name' => 'Satisfacción de capacitación', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'definition' => validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'),
    ]);

    return Application::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::OpenLink,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => $mode === SurveyMode::Anonymous ? ['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'] : [],
        'public_token_hash' => hash('sha256', OPEN_LINK),
        ...$overrides,
    ]);
}

/** Answers that complete the anonymous fixture without its instructor section. */
function openLinkAnswers(): array
{
    return ['q_complete' => 'no', 'q_format01' => 'Presencial', 'q_long0001' => 'ZZ-opinión-83'];
}

function postOpenLink(array $body, string $token = OPEN_LINK): TestResponse
{
    return test()->postJson(route('surveys.open.submit', $token), $body);
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->tenant->update(['trade_name' => 'Aceros del Norte']);
});

describe('opening it', function (): void {
    it('shows the survey of an open application, with its fields, its days and what the anonymous mode keeps', function (): void {
        $application = openLinkApplication($this->tenant);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('surveys/respond')
            ->where('state', 'answering')
            ->where('mode', 'anonymous')
            ->where('companyName', 'Aceros del Norte')
            ->where('title', 'Satisfacción de capacitación')
            ->where('definition', validSurveyDefinition())
            ->where('fields', [['label' => 'Curso', 'value' => 'Seguridad en almacén'], ['label' => 'Instructor', 'value' => 'Laura Pérez']])
            ->where('askName', false)
            ->where('notice', 'Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.')
            ->where('minGroupWarning', false)
            ->where('submitUrl', route('surveys.open.submit', OPEN_LINK))
            ->where('opensOn', 'lunes 1 de marzo')
            ->where('closesOn', 'lunes 8 de marzo'));
        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
    });

    it('tells the page it is no personal link: a shared phone keeps nothing and nothing resends by itself', function (): void {
        openLinkApplication($this->tenant);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page->where('personal', false));
    });

    it('asks for the name of an identified survey, and says RH reads it', function (): void {
        openLinkApplication($this->tenant, SurveyMode::Identified);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('mode', 'identified')
            ->where('askName', true)
            ->where('notice', 'Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.')
            ->where('fields', [])
            ->where('minGroupWarning', false));
    });

    it('warns that a very small group could be identified when the company set no minimum, and promises no hiding', function (): void {
        openLinkApplication($this->tenant, overrides: ['min_group' => 1]);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page
            ->where('minGroupWarning', true)
            ->where('notice', fn (string $notice) => ! str_contains($notice, 'grupo') && ! str_contains($notice, 'oculta')));
    });

    it('says why it does not take answers, with none of its questions', function (array $overrides, string $utc, string $state): void {
        openLinkApplication($this->tenant, overrides: $overrides);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        $this->get(route('surveys.open.show', OPEN_LINK))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state', $state)
            ->where('definition', null)
            ->where('fields', null)
            ->where('companyName', 'Aceros del Norte'));
    })->with([
        'scheduled to open tomorrow' => [['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-02'], '2027-03-02 03:00:00', 'not_open'],
        'closed' => [['status' => ApplicationStatus::Closed], '2027-03-02 03:00:00', 'closed'],
        'still open at 00:00 after its last day in Mexico' => [[], '2027-03-09 06:00:00', 'closed'],
    ]);

    it('still takes answers in the last second of its last day in Mexico', function (): void {
        openLinkApplication($this->tenant);
        $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));

        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
    });

    it('answers from 00:00 of its first day in Mexico, though the clock has not opened it yet', function (): void {
        openLinkApplication($this->tenant, overrides: ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04', 'closes_on' => '2027-03-11']);
        $this->travelTo(CarbonImmutable::parse('2027-03-04 06:00:00', 'UTC'));

        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
        postOpenLink(['answers' => openLinkAnswers()])->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'thanks'));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(1);
    });

    it('names the day it opens', function (): void {
        openLinkApplication($this->tenant, overrides: ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04', 'closes_on' => '2027-03-11']);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page
            ->where('state', 'not_open')->where('opensOn', 'jueves 4 de marzo'));
    });

    it('is not available while the company is blocked or without the module', function (Closure $stop): void {
        openLinkApplication($this->tenant);
        $stop($this->tenant);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state', 'suspended')->where('definition', null));
    })->with([
        'blocked' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    ]);

    it('leads nowhere for an unknown token, a draft, or the token every launched application by roster also has', function (Closure $make): void {
        $make($this->tenant);

        $this->get(route('surveys.open.show', OPEN_LINK))->assertNotFound();
        postOpenLink(['answers' => openLinkAnswers()])->assertNotFound();
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    })->with([
        'unknown' => [fn (Tenant $tenant) => openLinkApplication($tenant, overrides: ['public_token_hash' => hash('sha256', Str::random(40))])],
        'roster' => [fn (Tenant $tenant) => openLinkApplication($tenant, overrides: ['entry' => EntryChannel::Roster])],
    ]);

    it('keeps nothing in the browser and sends nothing along', function (): void {
        openLinkApplication($this->tenant);

        $response = $this->get(route('surveys.open.show', OPEN_LINK));

        expect($response->headers->get('Cache-Control'))->toContain('no-store')
            ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
    });

    it('lets a whole plant on one network open it, and stops whoever tries more', function (): void {
        openLinkApplication($this->tenant);

        foreach (range(1, 300) as $view) {
            $this->get(route('surveys.open.show', OPEN_LINK))->assertOk();
        }

        $this->get(route('surveys.open.show', OPEN_LINK))->assertTooManyRequests();
        // Another address still opens the same link.
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get(route('surveys.open.show', OPEN_LINK))->assertOk();
    });

    it('stops one link opened too often from many addresses', function (): void {
        openLinkApplication($this->tenant);

        foreach (range(1, 600) as $view) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.'.intdiv($view, 250).'.'.($view % 250)])->get(route('surveys.open.show', OPEN_LINK))->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->get(route('surveys.open.show', OPEN_LINK))->assertTooManyRequests();
    });
});

describe('answering it', function (): void {
    it('takes the answers and thanks, with nothing of the person', function (): void {
        $application = openLinkApplication($this->tenant);

        postOpenLink(['answers' => openLinkAnswers(), 'respondent_name' => 'Ana López'])->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('surveys/respond')->where('state', 'thanks')->where('definition', null));

        $response = AnonymousResponse::query()->withoutGlobalScopes()->sole();
        expect($response->application_id)->toBe($application->id)
            ->and($response->answers)->toEqual(['q_complete' => 'no', 'q_format01' => 'Presencial'])
            ->and(IdentifiedResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('serves many people by the same link', function (): void {
        openLinkApplication($this->tenant);

        postOpenLink(['answers' => openLinkAnswers()])->assertOk();
        postOpenLink(['answers' => openLinkAnswers()])->assertOk();

        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(2);
    });

    it('keeps the name of an identified survey from 1 to 120 characters', function (string $name, int $status): void {
        openLinkApplication($this->tenant, SurveyMode::Identified);

        $response = postOpenLink(['answers' => ['q_number01' => 3, 'q_other001' => 'Ventas'], 'respondent_name' => $name])->assertStatus($status);

        expect(IdentifiedResponse::query()->withoutGlobalScopes()->count())->toBe($status === 200 ? 1 : 0);
        if ($status === 422) {
            $response->assertJsonValidationErrors('respondent_name');
        }
    })->with([
        '120' => [str_repeat('á', 120), 200],
        '121' => [str_repeat('á', 121), 422],
        'blank' => ['   ', 422],
    ]);

    it('asks for the name when an identified survey gets none', function (): void {
        openLinkApplication($this->tenant, SurveyMode::Identified);

        postOpenLink(['answers' => ['q_number01' => 3, 'q_other001' => 'Ventas']])->assertUnprocessable()->assertJsonValidationErrors(['respondent_name' => 'Escriba su nombre.']);
    });

    it('says which required question is missing, by its key', function (): void {
        openLinkApplication($this->tenant);

        postOpenLink(['answers' => ['q_complete' => 'no']])->assertUnprocessable()->assertJsonValidationErrors(['answers.q_format01' => 'Esta pregunta es obligatoria.']);
    });

    it('sends an Inertia submission that does not hold back to the page, with the error beside its question', function (): void {
        openLinkApplication($this->tenant);
        $page = route('surveys.open.show', OPEN_LINK);

        $this->from($page)->post(route('surveys.open.submit', OPEN_LINK), ['answers' => ['q_complete' => 'no']], ['X-Inertia' => 'true'])
            ->assertRedirect($page)->assertSessionHasErrors(['answers.q_format01']);
    });

    it('sends a refused Inertia submission back to its own page, the browser sending no referrer, and keeps none of it in the session', function (array $body): void {
        openLinkApplication($this->tenant, SurveyMode::Identified);

        $this->post(route('surveys.open.submit', OPEN_LINK), $body, ['X-Inertia' => 'true'])
            ->assertRedirect(route('surveys.open.show', OPEN_LINK))
            ->assertSessionHasErrors();

        expect(session('_old_input'))->toBe([]);
    })->with([
        'an answer that does not hold' => [['answers' => ['q_number01' => 'doce', 'q_other001' => 'Ventas'], 'respondent_name' => 'ZZ-Nombre']],
        'a name too long' => [['answers' => ['q_number01' => 3], 'respondent_name' => str_repeat('a', 121)]],
        'answers that are not a list' => [['answers' => 'todas', 'respondent_name' => 'ZZ-Nombre']],
    ]);

    it('says it closed when it closed while the person answered, and keeps nothing', function (): void {
        $application = openLinkApplication($this->tenant);
        $this->get(route('surveys.open.show', OPEN_LINK))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
        $application->update(['status' => ApplicationStatus::Closed]);

        postOpenLink(['answers' => openLinkAnswers()])->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'closed')->where('definition', null));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('limits how often one address sends answers, without blocking another', function (): void {
        openLinkApplication($this->tenant);

        foreach (range(1, 120) as $attempt) {
            postOpenLink(['answers' => []])->assertUnprocessable();
        }

        postOpenLink(['answers' => []])->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson(route('surveys.open.submit', OPEN_LINK), ['answers' => openLinkAnswers()])->assertOk();
    });

    it('limits how often one link takes answers from many addresses', function (): void {
        openLinkApplication($this->tenant);

        foreach (range(1, 300) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => '10.1.'.intdiv($attempt, 250).'.'.($attempt % 250)])->postJson(route('surveys.open.submit', OPEN_LINK), ['answers' => []])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson(route('surveys.open.submit', OPEN_LINK), ['answers' => openLinkAnswers()])->assertTooManyRequests();
    });

    it('keeps nothing of the answer in the browser either', function (): void {
        openLinkApplication($this->tenant);

        expect(postOpenLink(['answers' => openLinkAnswers()])->headers->get('Cache-Control'))->toContain('no-store');
    });
});

describe('a link left open past the session', function (): void {
    it('sends a submission whose session expired back to the same survey, in «usted», with nothing taken', function (): void {
        // CSRF is only verified outside unit tests.
        app()->detectEnvironment(fn (): string => 'local');
        openLinkApplication($this->tenant);
        $url = route('surveys.open.submit', OPEN_LINK);

        $this->post($url, ['answers' => openLinkAnswers()], ['X-Inertia' => 'true'])
            ->assertRedirect($url)
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => [
                'type' => 'info',
                'message' => 'La página se actualizó por seguridad. Sus respuestas siguen guardadas en este dispositivo: envíelas de nuevo.',
            ]]);

        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('answers too many sends with a word in «usted»', function (): void {
        openLinkApplication($this->tenant);
        $url = route('surveys.open.submit', OPEN_LINK);
        foreach (range(1, 120) as $attempt) {
            $this->postJson($url, ['answers' => []]);
        }

        $this->from($url)->post($url, ['answers' => []], ['X-Inertia' => 'true'])
            ->assertRedirect($url)
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => ['type' => 'error', 'message' => 'Demasiados intentos. Espere un minuto y vuelva a intentarlo.']]);
    });
});

describe('its QR', function (): void {
    /** The application of the test with its token stored as launching stores it, so the QR can be drawn again. */
    beforeEach(function (): void {
        $this->application = openLinkApplication($this->tenant, overrides: ['public_token_encrypted' => Illuminate\Support\Facades\Crypt::encryptString(OPEN_LINK)]);
        $this->survey = Survey::query()->withoutGlobalScopes()->findOrFail($this->application->survey_id);
    });

    it('draws the exact address of the open link, kept from the browser', function (): void {
        $response = $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.qr', [$this->tenant, $this->survey, $this->application]));

        $response->assertOk()->assertHeader('Content-Type', 'image/svg+xml');
        expect($response->getContent())->toBe((new QrCode)->svg(route('surveys.open.show', OPEN_LINK)))
            ->and($response->headers->get('Cache-Control'))->toContain('no-store');
    });

    it('is drawn for whoever sees the survey, and for nobody else', function (Closure $who, int $status): void {
        $this->actingAs($who($this->tenant, $this->survey))->get(route('tenant.surveys.applications.qr', [$this->tenant, $this->survey, $this->application]))->assertStatus($status);
    })->with([
        'its creator, a viewer' => [function (Tenant $tenant, Survey $survey) {
            $viewer = memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Viewer);
            $survey->update(['owner_user_id' => $viewer->id]);

            return $viewer;
        }, 200],
        'a viewer it was not shared with' => [fn (Tenant $tenant) => memberOf($tenant, App\Modules\Tenancy\Enums\TenantRole::Viewer), 404],
        // view-surveys is the panel's gate (RoutePermissions): without it, a 403 before any survey is looked at.
        'its creator, without view-surveys' => [function (Tenant $tenant, Survey $survey) {
            $creator = memberHolding($tenant, ['manage-surveys']);
            $survey->update(['owner_user_id' => $creator->id]);

            return $creator;
        }, 403],
    ]);

    it('is drawn only for an open link of this company that launched', function (array $overrides): void {
        $this->application->update($overrides);

        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.qr', [$this->tenant, $this->survey, $this->application]))->assertNotFound();
    })->with([
        'by roster' => [['entry' => EntryChannel::Roster]],
        'a draft, with no token yet' => [['status' => ApplicationStatus::Draft, 'public_token_hash' => null, 'public_token_encrypted' => null]],
    ]);

    it('is a 404 for another company', function (): void {
        $other = surveysCompany();

        $this->actingAs(ownerOf($other))->get(route('tenant.surveys.applications.qr', [$other, $this->survey, $this->application]))->assertNotFound();
    });
});
