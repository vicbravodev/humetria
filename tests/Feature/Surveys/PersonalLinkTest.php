<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Http\Controllers\RespondController;
use App\Modules\Surveys\Http\Requests\SubmitPersonalLinkRequest;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Providers\SurveysServiceProvider;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Str;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RespondController::class, SubmitPersonalLinkRequest::class, SurveysServiceProvider::class);

/*
 * The personal link of an invitation (/s/r/{token}): the person of the roster opens it from their message, with no account,
 * and answers once. The token is the credential, found by its hash; the server knows who they are, they never type it.
 */

/** A roster application of `$tenant`, launched and open from 2027-03-01 to 2027-03-08. */
function personalLinkApplication(Tenant $tenant, SurveyMode $mode = SurveyMode::Anonymous, array $overrides = []): Application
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
        'entry' => EntryChannel::Roster,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => $mode === SurveyMode::Anonymous ? ['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'] : [],
        'public_token_hash' => hash('sha256', Str::random(40)),
        ...$overrides,
    ]);
}

/** The invitation of a person to `$application`, with its link live; returns the link's token beside it. */
function personalInvitation(Application $application, array $overrides = []): array
{
    $invitation = Invitation::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, ...$overrides]);

    return [$invitation, $invitation->rotateToken()];
}

/** Answers that complete the anonymous fixture without its instructor section, with one text. */
function personalAnswers(): array
{
    return ['q_complete' => 'no', 'q_format01' => 'Presencial', 'q_long0001' => 'ZZ-opinión-27'];
}

/** Answers that complete the identified fixture. */
function personalIdentifiedAnswers(): array
{
    return ['q_number01' => 3, 'q_other001' => 'Ventas'];
}

function postPersonalLink(string $token, array $answers): TestResponse
{
    return test()->postJson(route('surveys.respond.submit', $token), ['answers' => $answers]);
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->tenant->update(['trade_name' => 'Aceros del Norte']);
});

describe('opening it', function (): void {
    it('shows the survey of the invitation, never asking for a name', function (SurveyMode $mode, string $notice): void {
        $application = personalLinkApplication($this->tenant, $mode);
        [, $token] = personalInvitation($application);

        $this->get(route('surveys.respond.show', $token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('surveys/respond')
            ->where('state', 'answering')
            ->where('mode', $mode->value)
            ->where('companyName', 'Aceros del Norte')
            ->where('title', 'Satisfacción de capacitación')
            ->where('definition', validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'))
            ->where('askName', false)
            ->where('notice', $notice)
            ->where('submitUrl', route('surveys.respond.submit', $token))
            ->where('opensOn', 'lunes 1 de marzo')
            ->where('closesOn', 'lunes 8 de marzo'));
    })->with([
        'anonymous' => [SurveyMode::Anonymous, 'Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.'],
        'identified' => [SurveyMode::Identified, 'Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.'],
    ]);

    it('tells the page it is the link of one person: it resends by itself and its closed answers may wait on their phone', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('personal', true));
    });

    it('sends nothing of the person, not even to an identified survey', function (): void {
        $employee = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'ZZ-Nombre ZZ-Apellido']);
        [$invitation, $token] = personalInvitation(personalLinkApplication($this->tenant, SurveyMode::Identified), ['employee_id' => $employee->id]);

        $props = json_encode($this->get(route('surveys.respond.show', $token))->viewData('page')['props'], JSON_THROW_ON_ERROR);

        expect($props)->not->toContain('ZZ-Nombre')->not->toContain('ZZ-Apellido')->not->toContain($employee->id)->not->toContain($invitation->id);
    });

    it('does not spend the link when it is only opened, as a mail filter opens links', function (): void {
        [$invitation, $token] = personalInvitation(personalLinkApplication($this->tenant));
        $before = $invitation->refresh()->getAttributes();

        $this->get(route('surveys.respond.show', $token))->assertOk();
        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));

        expect($invitation->refresh()->getAttributes())->toBe($before);
    });

    it('says why it takes no answers, with none of its questions', function (array $application, array $invitation, string $state): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant, overrides: $application), $invitation);

        $this->get(route('surveys.respond.show', $token))->assertOk()->assertInertia(fn (Assert $page) => $page
            ->where('state', $state)
            ->where('definition', null)
            ->where('fields', null)
            ->where('companyName', 'Aceros del Norte'));
    })->with([
        'already answered' => [[], ['answered' => true], 'answered'],
        'cancelled' => [[], ['cancelled' => true], 'cancelled'],
        'closed' => [['status' => ApplicationStatus::Closed], [], 'closed'],
        // The close cancels whoever had not answered: the person reads that it closed, as the submission would say.
        'closed, its invitation cancelled' => [['status' => ApplicationStatus::Closed], ['cancelled' => true], 'closed'],
        // Whoever answered always reads that they did; the link is theirs, so it tells no one else anything.
        'closed after answering' => [['status' => ApplicationStatus::Closed], ['answered' => true], 'answered'],
        'past its last day after answering' => [['opens_on' => '2027-02-20', 'closes_on' => '2027-02-28'], ['answered' => true], 'answered'],
        'scheduled to open tomorrow' => [['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-02'], [], 'not_open'],
        'a draft' => [['status' => ApplicationStatus::Draft], [], 'invalid'],
    ]);

    it('takes answers from 00:00 of its first day in Mexico, though the clock has not opened it yet', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant, overrides: ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04', 'closes_on' => '2027-03-11']));
        $this->travelTo(CarbonImmutable::parse('2027-03-04 06:00:00', 'UTC'));

        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'thanks'));
    });

    it('is not available while the company is blocked or without the module', function (Closure $stop): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));
        $stop($this->tenant);

        $this->get(route('surveys.respond.show', $token))->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'suspended')->where('definition', null));
        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'suspended'));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    })->with([
        'blocked' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    ]);

    it('leads nowhere for a token that is no invitation\'s: unknown, rotated, or the open link of the application', function (): void {
        $application = personalLinkApplication($this->tenant, overrides: ['public_token_hash' => hash('sha256', 'Kq7Wm2Xz9Lp4Rt8Vn1Bw6Yc3Hd5Jf0Gs2Ae7UiOx')]);
        [$invitation, $old] = personalInvitation($application);
        $new = $invitation->rotateToken();

        foreach ([Str::random(64), $old, 'Kq7Wm2Xz9Lp4Rt8Vn1Bw6Yc3Hd5Jf0Gs2Ae7UiOx'] as $token) {
            $this->get(route('surveys.respond.show', $token))->assertNotFound();
            postPersonalLink($token, personalAnswers())->assertNotFound();
        }
        $this->get(route('surveys.respond.show', $new))->assertOk();
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('keeps nothing in the browser and sends nothing along', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        foreach ([$this->get(route('surveys.respond.show', $token)), postPersonalLink($token, personalAnswers())] as $response) {
            expect($response->headers->get('Cache-Control'))->toContain('no-store')
                ->and($response->headers->get('Referrer-Policy'))->toBe('no-referrer');
        }
    });
});

describe('answering it', function (): void {
    it('keeps the anonymous answer with the snapshot of the invitation and nothing else, and marks only «ya contestó»', function (): void {
        $application = personalLinkApplication($this->tenant);
        $center = WorkCenter::factory()->for($this->tenant)->create();
        $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        [$invitation, $token] = personalInvitation($application, ['work_center_id' => $center->id, 'area_id' => $area->id, 'tenure_band' => '1to3']);
        $before = $invitation->refresh()->getAttributes();

        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page
            ->component('surveys/respond')->where('state', 'thanks')->where('definition', null)
            ->where('fields', [['label' => 'Curso', 'value' => 'Seguridad en almacén'], ['label' => 'Instructor', 'value' => 'Laura Pérez']]));

        $row = AnonymousResponse::query()->withoutGlobalScopes()->sole()->getAttributes();
        expect(array_keys($row))->toEqualCanonicalizing(['id', 'tenant_id', 'application_id', 'work_center_id', 'area_id', 'tenure_band', 'answers'])
            ->and([$row['application_id'], $row['work_center_id'], $row['area_id'], $row['tenure_band']])->toBe([$application->id, $center->id, $area->id, '1to3'])
            ->and(json_encode($row, JSON_THROW_ON_ERROR))->not->toContain($invitation->id)->not->toContain($invitation->employee_id)
            ->and(AnonymousComment::query()->withoutGlobalScopes()->sole()->body)->toBe('ZZ-opinión-27')
            ->and(IdentifiedResponse::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and($invitation->refresh()->getAttributes())->toBe([...$before, 'answered' => true]);
    });

    it('keeps the identified answer with the person of the invitation, never a name they send', function (): void {
        $application = personalLinkApplication($this->tenant, SurveyMode::Identified);
        [$invitation, $token] = personalInvitation($application);

        $this->postJson(route('surveys.respond.submit', $token), ['answers' => personalIdentifiedAnswers(), 'respondent_name' => 'Otra Persona'])
            ->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'thanks'));

        $row = IdentifiedResponse::query()->withoutGlobalScopes()->sole();
        expect($row->employee_id)->toBe($invitation->employee_id)
            ->and($row->respondent_name)->toBeNull()
            ->and($row->application_id)->toBe($application->id);
    });

    it('takes one answer when it is sent twice, as from two tabs, and the second reads «Ya contestó»', function (SurveyMode $mode, array $answers): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant, $mode));

        postPersonalLink($token, $answers)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'thanks'));
        postPersonalLink($token, $answers)->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'answered')->where('definition', null)->where('fields', null));

        expect(AnonymousResponse::query()->withoutGlobalScopes()->count() + IdentifiedResponse::query()->withoutGlobalScopes()->count())->toBe(1);
        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'answered'));
    })->with([
        'anonymous' => [SurveyMode::Anonymous, personalAnswers()],
        'identified' => [SurveyMode::Identified, personalIdentifiedAnswers()],
    ]);

    it('rests an identified second answer on the unique index too, should the invitation not say it answered', function (): void {
        [$invitation, $token] = personalInvitation(personalLinkApplication($this->tenant, SurveyMode::Identified));
        postPersonalLink($token, personalIdentifiedAnswers())->assertOk();
        $invitation->update(['answered' => false]);

        $this->withoutExceptionHandling();
        expect(fn () => postPersonalLink($token, personalIdentifiedAnswers()))->toThrow(QueryException::class, 'survey_identified_responses_one_per_person')
            ->and(IdentifiedResponse::query()->withoutGlobalScopes()->count())->toBe(1);
    });

    it('says «Cerrada» when the application closed while the person answered, and keeps nothing', function (): void {
        $application = personalLinkApplication($this->tenant);
        [$invitation, $token] = personalInvitation($application);
        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'answering'));
        workIn($this->tenant);
        resolve(CloseApplication::class)->handle($application);

        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'closed')->where('definition', null));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0)
            ->and($invitation->refresh()->answered)->toBeFalse();
    });

    it('says «Ya contestó» to whoever answered, also once it closed, as opening it says', function (): void {
        $application = personalLinkApplication($this->tenant);
        [, $token] = personalInvitation($application);
        postPersonalLink($token, personalAnswers())->assertOk();
        workIn($this->tenant);
        resolve(CloseApplication::class)->handle($application);

        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'answered')->where('definition', null));
        $this->get(route('surveys.respond.show', $token))->assertInertia(fn (Assert $page) => $page->where('state', 'answered'));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(1);
    });

    it('says «No disponible» for a cancelled invitation, and keeps nothing', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant), ['cancelled' => true]);

        postPersonalLink($token, personalAnswers())->assertOk()->assertInertia(fn (Assert $page) => $page->where('state', 'cancelled'));
        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('says which required question is missing, by its key', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        postPersonalLink($token, ['q_complete' => 'no'])->assertUnprocessable()->assertJsonValidationErrors(['answers.q_format01' => 'Esta pregunta es obligatoria.']);
    });

    it('sends a refused Inertia submission back to its own page, the browser sending no referrer, and keeps none of it in the session', function (array $body): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        $this->post(route('surveys.respond.submit', $token), $body, ['X-Inertia' => 'true'])
            ->assertRedirect(route('surveys.respond.show', $token))
            ->assertSessionHasErrors();

        expect(session('_old_input'))->toBe([]);
    })->with([
        'an answer that does not hold' => [['answers' => ['q_complete' => 'no']]],
        'answers that are not a list' => [['answers' => 'todas']],
    ]);
});

describe('a link left open past the session', function (): void {
    it('sends a submission whose session expired back to the same survey, in «usted», with nothing taken', function (): void {
        // CSRF is only verified outside unit tests.
        app()->detectEnvironment(fn (): string => 'local');
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));
        $url = route('surveys.respond.submit', $token);

        $this->post($url, ['answers' => personalAnswers()], ['X-Inertia' => 'true'])
            ->assertRedirect($url)
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => [
                'type' => 'info',
                'message' => 'La página se actualizó por seguridad. Sus respuestas siguen guardadas en este dispositivo: envíelas de nuevo.',
            ]]);

        expect(AnonymousResponse::query()->withoutGlobalScopes()->count())->toBe(0);
    });

    it('answers too many sends with a word in «usted»', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));
        $url = route('surveys.respond.submit', $token);
        foreach (range(1, 10) as $attempt) {
            $this->postJson($url, ['answers' => []]);
        }

        $this->from($url)->post($url, ['answers' => []], ['X-Inertia' => 'true'])
            ->assertRedirect($url)
            ->assertSessionHas(Inertia\Support\SessionKey::FLASH_DATA, ['toast' => ['type' => 'error', 'message' => 'Demasiados intentos. Espere un minuto y vuelva a intentarlo.']]);
    });
});

describe('its limits', function (): void {
    it('lets one person open their link a few times a minute, and stops whoever opens it more', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        foreach (range(1, 30) as $view) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$view}"])->get(route('surveys.respond.show', $token))->assertOk();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->get(route('surveys.respond.show', $token))->assertTooManyRequests();
        [, $other] = personalInvitation(personalLinkApplication($this->tenant));
        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->get(route('surveys.respond.show', $other))->assertOk();
    });

    it('lets a whole plant on one network open its links, and stops one address that tries links in bulk', function (): void {
        foreach (range(1, 300) as $attempt) {
            $this->get(route('surveys.respond.show', Str::random(64)))->assertNotFound();
        }

        $this->get(route('surveys.respond.show', Str::random(64)))->assertTooManyRequests();
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->get(route('surveys.respond.show', Str::random(64)))->assertNotFound();
    });

    it('limits how often one link sends answers', function (): void {
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));

        foreach (range(1, 10) as $attempt) {
            $this->withServerVariables(['REMOTE_ADDR' => "10.1.0.{$attempt}"])->postJson(route('surveys.respond.submit', $token), ['answers' => []])->assertUnprocessable();
        }

        $this->withServerVariables(['REMOTE_ADDR' => '10.9.9.9'])->postJson(route('surveys.respond.submit', $token), ['answers' => personalAnswers()])->assertTooManyRequests();
    });

    it('limits how often one address sends answers, without blocking another', function (): void {
        foreach (range(1, 120) as $attempt) {
            postPersonalLink(Str::random(64), [])->assertNotFound();
        }

        postPersonalLink(Str::random(64), [])->assertTooManyRequests();
        [, $token] = personalInvitation(personalLinkApplication($this->tenant));
        $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.2'])->postJson(route('surveys.respond.submit', $token), ['answers' => personalAnswers()])->assertOk();
    });
});
