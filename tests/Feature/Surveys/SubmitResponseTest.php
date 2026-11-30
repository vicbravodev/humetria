<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Actions\SubmitResponse;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Exceptions\ApplicationUnavailable;
use App\Modules\Surveys\Models\AnonymousComment;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\AnswerGate;
use App\Modules\Surveys\Support\ApplicationAvailability;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

mutates(SubmitResponse::class, Respondent::class, ApplicationAvailability::class, AnswerGate::class);

/*
 * Taking one person's answers: under the lock of its application (and of the invitation, by roster), only while it is open
 * and its last day has not ended in Mexico. Anonymous rows keep no one and no time, their texts apart; identified rows keep
 * the person of the roster or the name written on an open link.
 */

/** An application of `$tenant` launched and open, with its version frozen on a fixture of the mode. */
function respondingApplication(Tenant $tenant, SurveyMode $mode = SurveyMode::Anonymous, EntryChannel $entry = EntryChannel::OpenLink, array $overrides = []): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'mode' => $mode, 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'definition' => validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'),
    ]);

    return Application::factory()->open()->create([
        'tenant_id' => $tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => $entry,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        // Launching gives every application a token; only an open link's is known here.
        'public_token_hash' => hash('sha256', $entry === EntryChannel::OpenLink ? 'open-token' : Illuminate\Support\Str::random(40)),
        ...$overrides,
    ]);
}

/** A complete answer to the anonymous fixture that shows the instructor section and writes both texts. */
function anonymousAnswers(array $overrides = []): array
{
    return [
        'q_complete' => 'yes',
        'q_format01' => 'Presencial',
        'q_clarity1' => 4,
        'q_matrix01' => [5, 3],
        'q_nps00001' => 9,
        'q_short001' => '  Más práctica  ',
        'q_long0001' => 'ZZ-texto-largo-41',
        ...$overrides,
    ];
}

/** A complete answer to the identified fixture with «Otra» written. */
function identifiedAnswers(array $overrides = []): array
{
    return ['q_number01' => 42, 'q_date0001' => '2027-02-14', 'q_other001' => ['other' => 'Almacén'], ...$overrides];
}

function submitTo(Application $application, Respondent $respondent, array $answers): void
{
    resolve(SubmitResponse::class)->handle($application, $respondent, $answers);
}

/** What the action threw, or null. */
function unavailableReason(Closure $submit): ?UnavailableReason
{
    try {
        $submit();
    } catch (ApplicationUnavailable $unavailable) {
        return $unavailable->reason;
    }

    return null;
}

function surveyRowsStored(): int
{
    return AnonymousResponse::query()->withoutGlobalScopes()->count()
        + AnonymousComment::query()->withoutGlobalScopes()->count()
        + IdentifiedResponse::query()->withoutGlobalScopes()->count();
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    workIn($this->tenant);
});

describe('by open link, anonymous', function (): void {
    it('keeps the values with no one and no time, each text apart and trimmed, and logs only the application and the mode', function (): void {
        Log::spy();
        $application = respondingApplication($this->tenant);

        submitTo($application, Respondent::openAnonymous(), anonymousAnswers());

        $response = AnonymousResponse::query()->sole();
        expect($response->answers)->toEqual(['q_complete' => 'yes', 'q_format01' => 'Presencial', 'q_clarity1' => 4, 'q_matrix01' => [5, 3], 'q_nps00001' => 9])
            ->and($response->only(['application_id', 'work_center_id', 'area_id', 'tenure_band']))->toBe(['application_id' => $application->id, 'work_center_id' => null, 'area_id' => null, 'tenure_band' => null])
            ->and(AnonymousComment::query()->orderBy('question_key')->get(['application_id', 'question_key', 'body'])->toArray())->toBe([
                ['application_id' => $application->id, 'question_key' => 'q_long0001', 'body' => 'ZZ-texto-largo-41'],
                ['application_id' => $application->id, 'question_key' => 'q_short001', 'body' => 'Más práctica'],
            ])
            ->and(IdentifiedResponse::query()->count())->toBe(0);
        Log::shouldHaveReceived('info')->with('surveys.response_submitted', ['application_id' => $application->id, 'mode' => 'anonymous'])->once();
    });

    it('stores nothing of a name written for an anonymous survey', function (): void {
        $application = respondingApplication($this->tenant);

        submitTo($application, Respondent::openIdentified('Ana López'), anonymousAnswers());

        expect(AnonymousResponse::query()->count())->toBe(1)
            ->and(IdentifiedResponse::query()->count())->toBe(0)
            ->and(json_encode(DB::table('survey_responses')->get(), JSON_THROW_ON_ERROR))->not->toContain('Ana López');
    });

    it('stores nothing when an answer does not hold, and says which one', function (): void {
        $application = respondingApplication($this->tenant);

        expect(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers(['q_clarity1' => 6])))
            ->toThrow(fn (ValidationException $error) => expect($error->errors())->toBe(['answers.q_clarity1' => ['Elija un valor de 1 a 5.']]));
        expect(surveyRowsStored())->toBe(0);
    });
});

describe('by open link, identified', function (): void {
    it('keeps the written name, trimmed, with the answers, the texts among them and the «Otra» text beside its choice', function (): void {
        Log::spy();
        $application = respondingApplication($this->tenant, SurveyMode::Identified);

        submitTo($application, Respondent::openIdentified('  Ana López  '), identifiedAnswers());

        $response = IdentifiedResponse::query()->sole();
        expect($response->only(['application_id', 'employee_id', 'respondent_name']))->toBe(['application_id' => $application->id, 'employee_id' => null, 'respondent_name' => 'Ana López'])
            ->and($response->answers)->toEqual(['q_number01' => 42, 'q_date0001' => '2027-02-14', 'q_other001' => '__other__', 'q_other001.other' => 'Almacén'])
            ->and($response->submitted_at->equalTo(now()))->toBeTrue()
            ->and(AnonymousResponse::query()->count() + AnonymousComment::query()->count())->toBe(0);
        Log::shouldHaveReceived('info')->with('surveys.response_submitted', ['application_id' => $application->id, 'mode' => 'identified'])->once();
    });

    it('takes two people who write the same name', function (): void {
        $application = respondingApplication($this->tenant, SurveyMode::Identified);

        submitTo($application, Respondent::openIdentified('Juan Pérez'), identifiedAnswers());
        submitTo($application, Respondent::openIdentified('Juan Pérez'), identifiedAnswers());

        expect(IdentifiedResponse::query()->count())->toBe(2);
    });

    it('asks for the name when none was written', function (): void {
        $application = respondingApplication($this->tenant, SurveyMode::Identified);

        expect(fn () => submitTo($application, Respondent::openAnonymous(), identifiedAnswers()))
            ->toThrow(fn (ValidationException $error) => expect($error->errors())->toBe(['respondent_name' => ['Escriba su nombre.']]));
        expect(surveyRowsStored())->toBe(0);
    });
});

describe('the written name', function (): void {
    it('takes up to 120 characters once trimmed, and no more', function (): void {
        expect(Respondent::openIdentified(' '.str_repeat('ñ', 120).' ')->name)->toBe(str_repeat('ñ', 120))
            ->and(fn () => Respondent::openIdentified(str_repeat('ñ', 121)))
            ->toThrow(fn (ValidationException $error) => expect($error->errors())->toBe(['respondent_name' => ['Use como máximo 120 caracteres.']]));
    });

    it('is not blank', function (): void {
        expect(fn () => Respondent::openIdentified("  \n "))
            ->toThrow(fn (ValidationException $error) => expect($error->errors())->toBe(['respondent_name' => ['Escriba su nombre.']]));
    });
});

describe('by roster', function (): void {
    it('copies the coarse group of the invitation into the anonymous row, never the invitation, and marks it answered', function (): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $center = WorkCenter::factory()->for($this->tenant)->create();
        $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'work_center_id' => $center->id, 'area_id' => $area->id, 'tenure_band' => '1to3']);

        submitTo($application, Respondent::roster($invitation), anonymousAnswers());

        $response = AnonymousResponse::query()->sole();
        expect($response->only(['work_center_id', 'area_id', 'tenure_band']))->toBe(['work_center_id' => $center->id, 'area_id' => $area->id, 'tenure_band' => '1to3'])
            ->and(json_encode($response->getAttributes(), JSON_THROW_ON_ERROR))->not->toContain($invitation->id)->not->toContain($invitation->employee_id)
            ->and($invitation->refresh()->answered)->toBeTrue();
    });

    it('keeps the person of the roster with an identified answer', function (): void {
        $application = respondingApplication($this->tenant, SurveyMode::Identified, EntryChannel::Roster);
        $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);

        submitTo($application, Respondent::roster($invitation), identifiedAnswers());

        expect(IdentifiedResponse::query()->sole()->only(['employee_id', 'respondent_name']))->toBe(['employee_id' => $invitation->employee_id, 'respondent_name' => null])
            ->and($invitation->refresh()->answered)->toBeTrue();
    });

    it('takes a link once', function (string $state, UnavailableReason $reason): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $invitation = Invitation::factory()->{$state}()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);

        expect(unavailableReason(fn () => submitTo($application, Respondent::roster($invitation), anonymousAnswers())))->toBe($reason)
            ->and(surveyRowsStored())->toBe(0);
    })->with([
        'answered' => ['answered', UnavailableReason::Answered],
        'cancelled' => ['cancelled', UnavailableReason::Cancelled],
    ]);

    it('tells whoever answered that they did before that it closed', function (array $overrides): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster, overrides: $overrides);
        $invitation = Invitation::factory()->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);

        expect(unavailableReason(fn () => submitTo($application, Respondent::roster($invitation), anonymousAnswers())))->toBe(UnavailableReason::Answered)
            ->and(surveyRowsStored())->toBe(0);
    })->with([
        'closed' => [['status' => ApplicationStatus::Closed]],
        'past its last day' => [['opens_on' => '2027-02-20', 'closes_on' => '2027-02-28']],
    ]);

    it('says it closed to a cancelled invitation of a closed application, as the close cancels whoever had not answered', function (): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster, overrides: ['status' => ApplicationStatus::Closed]);
        $invitation = Invitation::factory()->cancelled()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);

        expect(unavailableReason(fn () => submitTo($application, Respondent::roster($invitation), anonymousAnswers())))->toBe(UnavailableReason::Closed);
    });

    it('sees an answer or a cancellation that landed while the invitation in hand was read', function (): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::query()->whereKey($invitation->id)->update(['answered' => true]);

        expect(unavailableReason(fn () => submitTo($application, Respondent::roster($invitation), anonymousAnswers())))->toBe(UnavailableReason::Answered)
            ->and(surveyRowsStored())->toBe(0);
    });

    it('refuses an invitation of another application', function (): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $other = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $other->id]);

        expect(unavailableReason(fn () => submitTo($application, Respondent::roster($invitation), anonymousAnswers())))->toBe(UnavailableReason::Invalid)
            ->and($invitation->refresh()->answered)->toBeFalse();
    });

    it('holds the application and then the invitation', function (): void {
        $application = respondingApplication($this->tenant, entry: EntryChannel::Roster);
        $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        $locks = [];
        DB::listen(function ($query) use (&$locks): void {
            if (str_ends_with($query->sql, 'for update')) {
                $locks[] = $query->sql;
            }
        });

        submitTo($application, Respondent::roster($invitation), anonymousAnswers());

        expect($locks)->toHaveCount(2)
            ->and($locks[0])->toContain('from "survey_applications"')
            ->and($locks[1])->toContain('from "survey_invitations"');
    });
});

it('takes no one of the roster by its open link, and no open link with a person of the roster', function (): void {
    $roster = respondingApplication($this->tenant, entry: EntryChannel::Roster);
    $open = respondingApplication($this->tenant);
    $invitation = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $open->id]);

    expect(unavailableReason(fn () => submitTo($roster, Respondent::openAnonymous(), anonymousAnswers())))->toBe(UnavailableReason::Invalid)
        ->and(unavailableReason(fn () => submitTo($open, Respondent::roster($invitation), anonymousAnswers())))->toBe(UnavailableReason::Invalid)
        ->and(surveyRowsStored())->toBe(0);
});

describe('when it takes answers', function (): void {
    it('says why and stores nothing outside its days', function (array $overrides, UnavailableReason $reason): void {
        $application = respondingApplication($this->tenant, overrides: $overrides);

        expect(unavailableReason(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers())))->toBe($reason)
            ->and(surveyRowsStored())->toBe(0);
    })->with([
        'scheduled to open tomorrow' => [['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-02'], UnavailableReason::NotOpen],
        'a draft' => [['status' => ApplicationStatus::Draft], UnavailableReason::Invalid],
        'closed' => [['status' => ApplicationStatus::Closed], UnavailableReason::Closed],
    ]);

    it('takes answers from 00:00 of its first day in Mexico, before the clock opens it', function (string $utc, ?UnavailableReason $reason): void {
        $application = respondingApplication($this->tenant, overrides: ['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-04']);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        expect(unavailableReason(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers())))->toBe($reason)
            ->and(AnonymousResponse::query()->count())->toBe($reason === null ? 1 : 0);
    })->with([
        // The 4th starts at 06:00 UTC.
        'the last second before its first day' => ['2027-03-04 05:59:59', UnavailableReason::NotOpen],
        '00:00 of its first day' => ['2027-03-04 06:00:00', null],
    ]);

    it('takes answers until its last day ends in Mexico, still open or not', function (string $utc, ?UnavailableReason $reason): void {
        $application = respondingApplication($this->tenant);
        $this->travelTo(CarbonImmutable::parse($utc, 'UTC'));

        expect(unavailableReason(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers())))->toBe($reason);
    })->with([
        // The 8th ends at 06:00 UTC of the 9th.
        'the last second of its last day' => ['2027-03-09 05:59:59', null],
        '00:00 of the next day' => ['2027-03-09 06:00:00', UnavailableReason::Closed],
    ]);

    it('sees a close that landed after the page opened: «Cerrada», and nothing stored', function (): void {
        $application = respondingApplication($this->tenant);
        resolve(CloseApplication::class)->handle($application);

        expect($application->status)->toBe(ApplicationStatus::Open)
            ->and(unavailableReason(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers())))->toBe(UnavailableReason::Closed)
            ->and(surveyRowsStored())->toBe(0);
    });

    it('is suspended for a company that is blocked or lost the module', function (Closure $stop): void {
        $application = respondingApplication($this->tenant);
        $stop($this->tenant);
        workIn($this->tenant->refresh());

        expect(unavailableReason(fn () => submitTo($application, Respondent::openAnonymous(), anonymousAnswers())))->toBe(UnavailableReason::Suspended)
            ->and(surveyRowsStored())->toBe(0);
    })->with([
        'blocked' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    ]);
});

it('copies no employee of the roster into an open answer', function (): void {
    Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
    $application = respondingApplication($this->tenant, SurveyMode::Identified);

    submitTo($application, Respondent::openIdentified('Ana López'), identifiedAnswers());

    expect(IdentifiedResponse::query()->sole()->employee_id)->toBeNull();
});
