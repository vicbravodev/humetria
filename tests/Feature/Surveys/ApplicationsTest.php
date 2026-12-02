<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Organization\Models\Area;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Actions\CloseExpiredApplications;
use App\Modules\Surveys\Actions\CreateApplication;
use App\Modules\Surveys\Actions\ExtendApplication;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\OpenDueApplications;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Exceptions\ApplicationCannotLaunch;
use App\Modules\Surveys\Exceptions\VersionFrozen;
use App\Modules\Surveys\Http\Controllers\ApplicationController;
use App\Modules\Surveys\Http\Requests\ExtendApplicationRequest;
use App\Modules\Surveys\Http\Requests\StoreApplicationRequest;
use App\Modules\Surveys\Http\Requests\SuggestFieldValuesRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ApplicationFieldValues;
use App\Modules\Surveys\Support\FieldSuggestions;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Actions\SetGroupMinimum;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Event;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Exceptions;
use Illuminate\Support\Facades\Log;

mutates(CreateApplication::class, ApplicationFieldValues::class, LaunchApplication::class, OpenDueApplications::class, CloseApplication::class, CloseExpiredApplications::class, ExtendApplication::class, FieldSuggestions::class, SurveyClock::class, ApplicationController::class, StoreApplicationRequest::class, ExtendApplicationRequest::class, SuggestFieldValuesRequest::class);

/*
 * An application is one time a survey is applied: a draft with its name, its days in Mexico's time, how people enter,
 * the values of its fields and, by roster, its audience. Launching freezes the version and the mode, and the minimum per
 * group; the clock opens it at 00:00 of its first day in Mexico and closes it at 00:00 after its last one.
 */

/** A survey of `$tenant` made by `$creator`, with version 1 a draft holding a valid definition (fields «Curso» and «Instructor»). */
function applicationsSurvey(Tenant $tenant, User $creator): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);

    return $survey;
}

/**
 * What the form sends for a new application, open link from today to a week later, with `$overrides`.
 *
 * @param  array<string, mixed>  $overrides
 * @return array<string, mixed>
 */
function applicationPayload(array $overrides = []): array
{
    return [
        'name' => 'Seguridad en almacén · Monterrey',
        'entry' => 'open_link',
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => ['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'],
        'expected_count' => 30,
        ...$overrides,
    ];
}

beforeEach(function (): void {
    // 03:00 UTC of the 2nd is still the 1st in Mexico: «today» is 2027-03-01 everywhere below unless a test travels.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
    $this->survey = applicationsSurvey($this->tenant, $this->owner);
    workIn($this->tenant);
});

describe('creating an application', function (): void {
    it('creates a draft on the latest version with its name, days, fields and people expected, and logs it', function (): void {
        Log::spy();

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['name' => '  Primeros auxilios  ']))
            ->assertRedirect();

        $application = Application::query()->sole();
        expect($application->status)->toBe(ApplicationStatus::Draft)
            ->and($application->version_id)->toBe($this->survey->versions()->sole()->id)
            ->and($application->survey_id)->toBe($this->survey->id)
            ->and($application->name)->toBe('Primeros auxilios')
            ->and($application->entry)->toBe(EntryChannel::OpenLink)
            ->and($application->opens_on->toDateString())->toBe('2027-03-01')
            ->and($application->closes_on->toDateString())->toBe('2027-03-08')
            ->and($application->field_values)->toBe(['f_course01' => 'Seguridad en almacén', 'f_teacher1' => 'Laura Pérez'])
            ->and($application->audience)->toBe([])
            ->and($application->expected_count)->toBe(30)
            ->and($application->min_group)->toBeNull()
            ->and($application->public_token_hash)->toBeNull();
        Log::shouldHaveReceived('info')->with('surveys.application_created', ['survey_id' => $this->survey->id, 'application_id' => $application->id, 'entry' => 'open_link'])->once();
    });

    it('leaves the people expected empty when nobody says how many', function (): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['expected_count' => null, 'field_values' => []]))
            ->assertRedirect();

        expect(Application::query()->sole()->expected_count)->toBeNull()
            ->and(Application::query()->sole()->field_values)->toBe([]);
    });

    it('creates it on the newest version when there are several', function (): void {
        $this->survey->versions()->update(['frozen_at' => now()]);
        $second = SurveyVersion::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'number' => 2, 'definition' => validSurveyDefinition()]);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload())->assertRedirect();

        expect(Application::query()->sole()->version_id)->toBe($second->id);
    });

    it('refuses what does not hold', function (array $overrides, string $field): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload($overrides))
            ->assertUnprocessable()
            ->assertJsonValidationErrors($field);

        expect(Application::query()->count())->toBe(0);
    })->with([
        'no name' => [['name' => ''], 'name'],
        'a name of 121' => [['name' => str_repeat('a', 121)], 'name'],
        'an unknown entry' => [['entry' => 'kiosk'], 'entry'],
        'no opening day' => [['opens_on' => null], 'opens_on'],
        'an opening day that is not a date' => [['opens_on' => '01/03/2027'], 'opens_on'],
        'an opening day of yesterday in Mexico' => [['opens_on' => '2027-02-28'], 'opens_on'],
        'a closing day before the opening one' => [['opens_on' => '2027-03-05', 'closes_on' => '2027-03-04'], 'closes_on'],
        'a field the version does not have' => [['field_values' => ['f_other001' => 'Algo']], 'field_values'],
        'a field value of 121' => [['field_values' => ['f_course01' => str_repeat('a', 121)]], 'field_values.f_course01'],
        'an empty field value' => [['field_values' => ['f_course01' => '   ']], 'field_values.f_course01'],
        'a field value that is not text' => [['field_values' => ['f_course01' => ['a']]], 'field_values.f_course01'],
        'no one expected' => [['expected_count' => 0], 'expected_count'],
        'too many expected' => [['expected_count' => 100001], 'expected_count'],
        'a fraction of a person' => [['expected_count' => 2.5], 'expected_count'],
    ]);

    it('asks for the value of a required field, and takes the application without an optional one', function (): void {
        $definition = validSurveyDefinition();
        $definition['fields'][0]['required'] = true;
        $this->survey->versions()->update(['definition' => $definition]);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['field_values' => ['f_teacher1' => 'Laura Pérez']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_values.f_course01' => 'Este campo es obligatorio.']);
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['field_values' => ['f_course01' => '  ']]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['field_values.f_course01' => 'Cada campo lleva de 1 a 120 caracteres.']);
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['field_values' => ['f_course01' => 'Seguridad en almacén']]))
            ->assertRedirect();

        expect(Application::query()->sole()->field_values)->toBe(['f_course01' => 'Seguridad en almacén']);
    });

    it('takes an opening day of today in Mexico, the same as the closing day', function (): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['opens_on' => '2027-03-01', 'closes_on' => '2027-03-01']))
            ->assertRedirect();

        expect(Application::query()->count())->toBe(1);
    });

    it('takes exactly 100000 people expected', function (): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['expected_count' => 100000]))
            ->assertRedirect();

        expect(Application::query()->sole()->expected_count)->toBe(100000);
    });

    it('keeps a work center or an area sent twice only once', function (): void {
        $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id]);
        $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['entry' => 'roster', 'audience' => ['work_center_ids' => [$center->id, $center->id], 'area_ids' => [$area->id, $area->id]]]))
            ->assertRedirect();

        expect(Application::query()->sole()->audience)->toEqual(['work_center_ids' => [$center->id], 'area_ids' => [$area->id]]);
    });

    it('takes a field value of exactly 120 characters', function (): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['field_values' => ['f_course01' => str_repeat('a', 120)]]))
            ->assertRedirect();

        expect(Application::query()->sole()->field_values)->toBe(['f_course01' => str_repeat('a', 120)]);
    });

    it('asks a roster application for its audience, and keeps only its own work centers and areas', function (): void {
        $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id]);
        $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $store = fn (array $overrides) => $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['entry' => 'roster', ...$overrides]));

        $store([])->assertUnprocessable()->assertJsonValidationErrors('audience');
        $store(['audience' => ['work_center_ids' => [WorkCenter::factory()->create()->id], 'area_ids' => []]])->assertUnprocessable()->assertJsonValidationErrors('audience.work_center_ids');
        $store(['audience' => ['work_center_ids' => [], 'area_ids' => [Area::factory()->create()->id]]])->assertUnprocessable()->assertJsonValidationErrors('audience.area_ids');
        expect(Application::query()->count())->toBe(0);

        $store(['audience' => ['work_center_ids' => [$center->id], 'area_ids' => [$area->id]]])->assertRedirect();
        expect(Application::query()->sole()->audience)->toEqual(['work_center_ids' => [$center->id], 'area_ids' => [$area->id]]);
    });

    it('takes the whole company as the audience of a roster application', function (): void {
        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['entry' => 'roster', 'audience' => ['work_center_ids' => [], 'area_ids' => []]]))
            ->assertRedirect();

        expect(Application::query()->sole()->audience)->toEqual(['work_center_ids' => [], 'area_ids' => []]);
    });

    it('keeps no audience on an open link, whatever was sent', function (): void {
        $center = WorkCenter::factory()->create(['tenant_id' => $this->tenant->id]);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), applicationPayload(['audience' => ['work_center_ids' => [$center->id], 'area_ids' => []]]))
            ->assertRedirect();

        expect(Application::query()->sole()->audience)->toBe([]);
    });

    it('lets the database refuse fewer than one person expected', function (): void {
        expect(fn () => Application::factory()->create(['tenant_id' => $this->tenant->id, 'expected_count' => 0]))
            ->toThrow(QueryException::class, 'survey_applications_expected_count_positive');
    });

    it('answers 403 to a viewer it is shared with and 404 on a survey of another company', function (): void {
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'user_id' => $viewer->id]);
        $other = surveysCompany();
        $alien = applicationsSurvey($other, ownerOf($other));
        workIn($this->tenant);

        $this->actingAs($viewer)->postJson(route('tenant.surveys.applications.store', [$this->tenant, $this->survey]), [])->assertForbidden();
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.store', [$this->tenant, $alien]), applicationPayload())->assertNotFound();

        expect(Application::query()->withoutGlobalScopes()->count())->toBe(0);
    });
});

/**
 * A draft application of `$survey`'s newest version, open link from today (2027-03-01 in Mexico) to a week later.
 *
 * @param  array<string, mixed>  $overrides
 */
function draftApplication(Survey $survey, array $overrides = []): Application
{
    $version = $survey->versions()->orderByDesc('number')->firstOrFail();

    return Application::factory()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::OpenLink,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => ['f_course01' => 'Seguridad en almacén'],
        ...$overrides,
    ]);
}

describe('launching an application', function (): void {
    it('opens it today: freezes the version and the mode and the minimum per group, makes its open link, and audits it', function (): void {
        Log::spy();
        resolve(SetGroupMinimum::class)->handle($this->tenant, 7);
        $application = draftApplication($this->survey);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        $application->refresh();
        $token = Crypt::decryptString((string) $application->public_token_encrypted);
        expect($application->status)->toBe(ApplicationStatus::Open)
            ->and($application->min_group)->toBe(7)
            ->and($application->version->frozen_at?->toIso8601String())->toBe(now()->toIso8601String())
            ->and($this->survey->refresh()->mode_locked_at?->toIso8601String())->toBe(now()->toIso8601String())
            ->and(strlen($token))->toBe(40)
            ->and($application->public_token_hash)->toBe(hash('sha256', $token));
        $entry = AuditEntry::query()->where('event', 'surveys.application_launched')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($this->owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $this->survey->id, 'entry' => 'open_link', 'status' => 'open', 'min_group' => 7]);
        Log::shouldHaveReceived('info')->with('surveys.application_launched', ['survey_id' => $this->survey->id, 'application_id' => $application->id, 'status' => 'open', 'min_group' => 7])->once();
    });

    it('leaves the version unchangeable once launched: saving the draft answers 422', function (): void {
        $application = draftApplication($this->survey);
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        $this->actingAs($this->owner)
            ->putJson(route('tenant.surveys.builder.save', [$this->tenant, $this->survey, $application->version_id]), ['definition' => validSurveyDefinition()])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['definition' => VersionFrozen::MESSAGE]);
        $this->actingAs($this->owner)
            ->putJson(route('tenant.surveys.mode', [$this->tenant, $this->survey]), ['mode' => 'identified'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('mode');
    });

    it('keeps the minimum it froze when the company changes its own afterwards', function (): void {
        $application = draftApplication($this->survey);
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        resolve(SetGroupMinimum::class)->handle($this->tenant, 12);

        expect($application->refresh()->min_group)->toBe(5);
    });

    it('opens it when its first and last day are both today in Mexico', function (): void {
        $application = draftApplication($this->survey, ['opens_on' => '2027-03-01', 'closes_on' => '2027-03-01']);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
    });

    it('schedules it when its first day is tomorrow in Mexico', function (): void {
        $application = draftApplication($this->survey, ['opens_on' => '2027-03-02']);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Scheduled)
            ->and($application->public_token_hash)->not->toBeNull();
    });

    it('keeps when the version and the mode froze when a second application of the same version launches', function (): void {
        $first = draftApplication($this->survey);
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $first]))->assertRedirect();
        $frozenAt = $first->version()->sole()->frozen_at?->toIso8601String();
        $second = draftApplication($this->survey);

        $this->travel(2)->hours();
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $second]))->assertRedirect();

        expect($second->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and($second->version()->sole()->frozen_at?->toIso8601String())->toBe($frozenAt)
            ->and($this->survey->refresh()->mode_locked_at?->toIso8601String())->toBe($frozenAt)
            ->and($second->public_token_hash)->not->toBe($first->refresh()->public_token_hash);
    });

    it('refuses to launch what cannot open', function (Closure $prepare, string $field, string $message): void {
        $application = $prepare($this->survey);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors([$field => $message]);

        $application->refresh();
        expect($application->status)->toBe(ApplicationStatus::Draft)
            ->and($application->public_token_hash)->toBeNull()
            ->and($application->min_group)->toBeNull()
            ->and($application->version->frozen_at)->toBeNull()
            ->and($this->survey->refresh()->mode_locked_at)->toBeNull()
            ->and(AuditEntry::query()->where('event', 'surveys.application_launched')->count())->toBe(0);
    })->with([
        'a first day of yesterday in Mexico' => [fn (Survey $survey): Application => draftApplication($survey, ['opens_on' => '2027-02-28']), 'opens_on', ApplicationCannotLaunch::OPENS_ON_PAST],
        'a last day of yesterday in Mexico' => [fn (Survey $survey): Application => draftApplication($survey, ['opens_on' => '2027-02-27', 'closes_on' => '2027-02-28']), 'closes_on', ApplicationCannotLaunch::CLOSES_ON_PAST],
        'a version without questions' => [function (Survey $survey): Application {
            $survey->versions()->update(['definition' => ['sections' => [], 'fields' => []]]);

            return draftApplication($survey, ['field_values' => []]);
        }, 'definition', ApplicationCannotLaunch::NO_QUESTIONS],
        'a version with only an info block' => [function (Survey $survey): Application {
            $survey->versions()->update(['definition' => ['sections' => [['key' => 's_only0001', 'title' => 'Aviso', 'visibleWhen' => null, 'questions' => [['key' => 'q_info0001', 'type' => 'info', 'title' => 'Hola', 'required' => false]]]], 'fields' => []]]);

            return draftApplication($survey, ['field_values' => []]);
        }, 'definition', ApplicationCannotLaunch::NO_QUESTIONS],
        'a field the version no longer has' => [fn (Survey $survey): Application => draftApplication($survey, ['field_values' => ['f_gone0001' => 'Algo']]), 'field_values', 'Esta versión no tiene ese campo.'],
        'a field the version made required since' => [function (Survey $survey): Application {
            $definition = validSurveyDefinition();
            $definition['fields'][1]['required'] = true;
            $survey->versions()->update(['definition' => $definition]);

            return draftApplication($survey);
        }, 'field_values.f_teacher1', 'Este campo es obligatorio.'],
    ]);

    it('launches an application once: a launched or closed one answers 422 and stays as it was', function (Closure $state, ApplicationStatus $status): void {
        $application = Application::factory()->openLink()->{$state()}()->create(['tenant_id' => $this->tenant->id]);
        $survey = $application->survey;

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $survey, $application]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => ApplicationCannotLaunch::NOT_DRAFT]);

        expect($application->refresh()->status)->toBe($status);
    })->with([
        'scheduled' => [fn (): string => 'scheduled', ApplicationStatus::Scheduled],
        'open' => [fn (): string => 'open', ApplicationStatus::Open],
        'closed' => [fn (): string => 'closed', ApplicationStatus::Closed],
    ]);

    it('answers 404 to an application of another survey', function (): void {
        $other = applicationsSurvey($this->tenant, $this->owner);
        $application = draftApplication($other);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertNotFound();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Draft);
    });
});

/**
 * A launched application of `$survey` with `$status`, from `$opensOn` to `$closesOn`, its version frozen.
 */
function launchedApplication(Survey $survey, ApplicationStatus $status, string $opensOn, string $closesOn): Application
{
    $application = draftApplication($survey, ['opens_on' => $opensOn, 'closes_on' => $closesOn]);
    $application->version()->sole()->update(['frozen_at' => now()]);
    $application->update(['status' => $status, 'min_group' => 5, 'public_token_hash' => hash('sha256', $application->id)]);

    return $application;
}

describe('the clock', function (): void {
    it('opens a scheduled application at 00:00 of its first day in Mexico, and not before', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-02', '2027-03-08');
        Log::spy();

        $this->travelTo(CarbonImmutable::parse('2027-03-02 05:59:59', 'UTC'));
        $this->artisan('surveys:open-due')->assertSuccessful();
        expect($application->refresh()->status)->toBe(ApplicationStatus::Scheduled);

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 1')->assertSuccessful();
        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
        Log::shouldHaveReceived('info')->with('surveys.application_opened', ['survey_id' => $this->survey->id, 'application_id' => $application->id])->once();

        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 0')->assertSuccessful();
    });

    it('opens at 00:00 in Mexico a scheduled application whose first and last day are both today', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-02', '2027-03-02');

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 1')->assertSuccessful();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
    });

    it('does not open an application closed by hand between finding it due and locking it', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-01', '2027-03-08');
        // The first read is the query of the due ones; before the lock reads it again, someone closes it.
        $closedMeanwhile = false;
        Application::retrieved(function (Application $read) use (&$closedMeanwhile): void {
            if (! $closedMeanwhile) {
                $closedMeanwhile = true;
                DB::table('survey_applications')->where('id', $read->id)->update(['status' => ApplicationStatus::Closed->value]);
            }
        });

        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 0')->assertSuccessful();

        expect($closedMeanwhile)->toBeTrue()
            ->and($application->refresh()->status)->toBe(ApplicationStatus::Closed);
    });

    it('never opens a scheduled application whose last day is over too: the close of each hour takes it', function (): void {
        // The scheduler was down for days: opening it now would only send people to a survey that closes at once.
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-02-20', '2027-02-28');

        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 0')->assertSuccessful();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Scheduled);
    });

    it('keeps opening the other companies\' applications when one fails, and reports the failure', function (): void {
        $broken = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-02', '2027-03-08');
        $other = surveysCompany();
        workIn($other);
        $fine = launchedApplication(applicationsSurvey($other, ownerOf($other)), ApplicationStatus::Scheduled, '2027-03-02', '2027-03-08');
        workIn($this->tenant);
        Exceptions::fake();
        // Opening the first one fails (say, the database hiccups); the other company's must still open.
        Application::updating(function (Application $application) use ($broken): void {
            throw_if($application->id === $broken->id, new RuntimeException('Database hiccup'));
        });

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 1')->assertSuccessful();

        Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'Database hiccup');
        expect(Application::query()->withoutGlobalScopes()->findOrFail($fine->id)->status)->toBe(ApplicationStatus::Open)
            ->and(Application::query()->withoutGlobalScopes()->findOrFail($broken->id)->status)->toBe(ApplicationStatus::Scheduled);
    });

    it('keeps closing the other companies\' applications when one fails, and reports the failure', function (): void {
        $broken = launchedApplication($this->survey, ApplicationStatus::Open, '2027-02-20', '2027-02-27');
        $other = surveysCompany();
        workIn($other);
        $fine = launchedApplication(applicationsSurvey($other, ownerOf($other)), ApplicationStatus::Open, '2027-02-20', '2027-02-27');
        workIn($this->tenant);
        Exceptions::fake();
        // Closing the first one fails (say, the database hiccups); the other company's must still close.
        Application::updating(function (Application $application) use ($broken): void {
            throw_if($application->id === $broken->id, new RuntimeException('Database hiccup'));
        });

        $this->travelTo(CarbonImmutable::parse('2027-03-03 06:00:00', 'UTC'));
        $this->artisan('surveys:close-expired')->expectsOutput('Aplicaciones cerradas: 1')->assertSuccessful();

        Exceptions::assertReported(fn (RuntimeException $failure): bool => $failure->getMessage() === 'Database hiccup');
        expect(Application::query()->withoutGlobalScopes()->findOrFail($fine->id)->status)->toBe(ApplicationStatus::Closed)
            ->and(Application::query()->withoutGlobalScopes()->findOrFail($broken->id)->status)->toBe(ApplicationStatus::Open);
    });

    it('keeps an application open the whole of its last day in Mexico and closes it at 00:00 of the next one', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Open, '2027-03-01', '2027-03-02');

        $this->travelTo(CarbonImmutable::parse('2027-03-03 05:59:59', 'UTC'));
        $this->artisan('surveys:close-expired')->assertSuccessful();
        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);

        $this->travelTo(CarbonImmutable::parse('2027-03-03 06:00:00', 'UTC'));
        $this->artisan('surveys:close-expired')->expectsOutput('Aplicaciones cerradas: 1')->assertSuccessful();
        expect($application->refresh()->status)->toBe(ApplicationStatus::Closed)
            ->and(AuditEntry::query()->where('event', 'surveys.application_closed')->sole()->metadata)->toEqual(['survey_id' => $this->survey->id, 'automatic' => true])
            ->and(AuditEntry::query()->where('event', 'surveys.application_closed')->sole()->actor_id)->toBeNull();
    });

    it('closes a scheduled application whose days all went by, in every company, and leaves the rest', function (): void {
        $scheduled = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-02-20', '2027-02-27');
        $draft = draftApplication($this->survey, ['opens_on' => '2027-02-20', 'closes_on' => '2027-02-27']);
        $closed = launchedApplication($this->survey, ApplicationStatus::Closed, '2027-02-20', '2027-02-27');
        $other = surveysCompany();
        workIn($other);
        $theirs = launchedApplication(applicationsSurvey($other, ownerOf($other)), ApplicationStatus::Open, '2027-02-20', '2027-02-27');
        workIn($this->tenant);
        Exceptions::fake();
        // A draft or a closed application is not even locked: the lock would hold its row against the people answering.
        $locks = 0;
        DB::listen(function (QueryExecuted $query) use (&$locks): void {
            $locks += str_contains($query->sql, 'from "survey_applications"') && str_ends_with($query->sql, 'for update') ? 1 : 0;
        });

        $this->artisan('surveys:close-expired')->expectsOutput('Aplicaciones cerradas: 2')->assertSuccessful();

        // A draft or a closed application is never tried: trying it would fail and be reported.
        Exceptions::assertNothingReported();
        expect($locks)->toBe(2);

        expect($scheduled->refresh()->status)->toBe(ApplicationStatus::Closed)
            ->and($draft->refresh()->status)->toBe(ApplicationStatus::Draft)
            ->and($closed->refresh()->status)->toBe(ApplicationStatus::Closed)
            ->and(Application::query()->withoutGlobalScopes()->findOrFail($theirs->id)->status)->toBe(ApplicationStatus::Closed)
            ->and(AuditEntry::query()->withoutGlobalScopes()->where('event', 'surveys.application_closed')->pluck('tenant_id')->all())->toEqualCanonicalizing([$this->tenant->id, $other->id]);
    });

    it('opens and closes every hour, once and without overlapping', function (): void {
        $events = collect(app(Schedule::class)->events())->filter(fn (Event $event): bool => str_contains($event->command ?? '', 'surveys:'));

        expect($events->map(fn (Event $event): string => $event->expression)->values()->all())->toBe(['0 * * * *', '0 * * * *'])
            ->and($events->every(fn (Event $event): bool => $event->timezone === 'America/Mexico_City' && $event->onOneServer && $event->withoutOverlapping))->toBeTrue();
    });
});

describe('closing an application', function (): void {
    it('closes it by hand, cancels the invitations nobody answered, logs and audits it', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Open, '2027-03-01', '2027-03-08');
        $pending = Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        $answered = Invitation::factory()->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->cancelled()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        $elsewhere = Invitation::factory()->create(['tenant_id' => $this->tenant->id]);
        Log::spy();

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.close', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Closed)
            ->and($pending->refresh()->cancelled)->toBeTrue()
            ->and($answered->refresh()->cancelled)->toBeFalse()
            ->and($elsewhere->refresh()->cancelled)->toBeFalse();
        $entry = AuditEntry::query()->where('event', 'surveys.application_closed')->sole();
        expect($entry->subject_id)->toBe($application->id)
            ->and($entry->actor_id)->toBe($this->owner->id)
            ->and($entry->metadata)->toEqual(['survey_id' => $this->survey->id, 'automatic' => false]);
        Log::shouldHaveReceived('info')->with('surveys.application_closed', ['survey_id' => $this->survey->id, 'application_id' => $application->id, 'automatic' => false, 'cancelled_invitations' => 1])->once();
    });

    it('closes a scheduled one before it opens', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-05', '2027-03-08');

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.close', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Closed);
    });

    it('closes only a launched application, once: a draft or a closed one answers 422', function (ApplicationStatus $status, string $message): void {
        $application = $status === ApplicationStatus::Draft ? draftApplication($this->survey) : launchedApplication($this->survey, $status, '2027-02-20', '2027-02-27');

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.close', [$this->tenant, $this->survey, $application]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => $message]);

        expect($application->refresh()->status)->toBe($status)
            ->and(AuditEntry::query()->where('event', 'surveys.application_closed')->count())->toBe(0);
    })->with([
        'a draft' => [ApplicationStatus::Draft, CloseApplication::NOT_LAUNCHED],
        'a closed one' => [ApplicationStatus::Closed, CloseApplication::ALREADY_CLOSED],
    ]);

    it('never opens again: a closed application can be neither launched nor opened by the clock', function (): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Open, '2027-03-01', '2027-03-08');
        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.close', [$this->tenant, $this->survey, $application]))->assertRedirect();

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertUnprocessable();
        $this->artisan('surveys:open-due')->assertSuccessful();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Closed);
    });
});

describe('extending an application', function (): void {
    it('moves its last day forward, open or scheduled, and logs it', function (ApplicationStatus $status): void {
        $application = launchedApplication($this->survey, $status, '2027-03-01', '2027-03-08');
        Log::spy();

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.extend', [$this->tenant, $this->survey, $application]), ['closes_on' => '2027-03-09'])
            ->assertRedirect();

        expect($application->refresh()->closes_on->toDateString())->toBe('2027-03-09')
            ->and($application->status)->toBe($status);
        Log::shouldHaveReceived('info')->with('surveys.application_extended', ['survey_id' => $this->survey->id, 'application_id' => $application->id, 'from' => '2027-03-08', 'to' => '2027-03-09'])->once();
    })->with([ApplicationStatus::Open, ApplicationStatus::Scheduled]);

    it('extends a scheduled application without telling anyone', function (): void {
        // H13: nobody was sent a link yet; a row with an earlier send date still gets nothing while it waits to open.
        $application = launchedApplication($this->survey, ApplicationStatus::Scheduled, '2027-03-03', '2027-03-08');
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_at' => null]);
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Illuminate\Support\Facades\Bus::fake();
        Illuminate\Support\Facades\Notification::fake();

        resolve(ExtendApplication::class)->handle($application, CarbonImmutable::parse('2027-03-10'));

        expect($application->refresh()->closes_on->toDateString())->toBe('2027-03-10');
        Illuminate\Support\Facades\Bus::assertNothingBatched();
        Illuminate\Support\Facades\Notification::assertNothingSent();
    });

    it('never moves it back nor leaves it where it is', function (string $closesOn): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Open, '2027-03-01', '2027-03-08');

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.extend', [$this->tenant, $this->survey, $application]), ['closes_on' => $closesOn])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['closes_on' => ExtendApplication::NOT_LATER]);

        expect($application->refresh()->closes_on->toDateString())->toBe('2027-03-08');
    })->with(['a day earlier' => ['2027-03-07'], 'the same day' => ['2027-03-08']]);

    it('extends only an application that is still taking answers or waiting to', function (Closure $prepare): void {
        $application = $prepare($this->survey);
        $before = $application->closes_on->toDateString();

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.extend', [$this->tenant, $this->survey, $application]), ['closes_on' => '2027-03-20'])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['status' => ExtendApplication::NOT_RUNNING]);

        expect($application->refresh()->closes_on->toDateString())->toBe($before);
    })->with([
        'a draft' => [fn (Survey $survey): Application => draftApplication($survey)],
        'a closed one' => [fn (Survey $survey): Application => launchedApplication($survey, ApplicationStatus::Closed, '2027-02-20', '2027-02-27')],
        'an open one whose last day ended in Mexico before the clock closed it' => [fn (Survey $survey): Application => launchedApplication($survey, ApplicationStatus::Open, '2027-02-20', '2027-02-28')],
    ]);

    it('asks for a last day that is a date', function (mixed $closesOn): void {
        $application = launchedApplication($this->survey, ApplicationStatus::Open, '2027-03-01', '2027-03-08');

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.extend', [$this->tenant, $this->survey, $application]), ['closes_on' => $closesOn])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('closes_on');
    })->with(['missing' => [null], 'not a date' => ['9 de marzo']]);
});

describe('suggesting the values of a field', function (): void {
    it('offers up to 10 values already used in this survey, once each and by name', function (): void {
        foreach (range(1, 11) as $n) {
            draftApplication($this->survey, ['field_values' => ['f_teacher1' => sprintf('Instructor %02d', $n)]]);
        }
        draftApplication($this->survey, ['field_values' => ['f_teacher1' => 'Instructor 01']]);

        $values = $this->actingAs($this->owner)
            ->getJson(route('tenant.surveys.fields.suggest', [$this->tenant, $this->survey, 'f_teacher1']))
            ->assertOk()
            ->json();

        expect($values)->toHaveCount(10)
            ->and($values[0])->toBe(['value' => 'Instructor 01', 'label' => 'Instructor 01'])
            ->and($values[9])->toBe(['value' => 'Instructor 10', 'label' => 'Instructor 10']);
    });

    it('finds what was typed, case and accents aside, and nothing of another survey, field or company', function (): void {
        draftApplication($this->survey, ['field_values' => ['f_teacher1' => 'Laura Pérez', 'f_course01' => 'Perforación']]);
        draftApplication($this->survey, ['field_values' => ['f_teacher1' => 'Mario Ruiz']]);
        draftApplication(applicationsSurvey($this->tenant, $this->owner), ['field_values' => ['f_teacher1' => 'Pedro Pérez']]);
        $other = surveysCompany();
        workIn($other);
        draftApplication(applicationsSurvey($other, ownerOf($other)), ['field_values' => ['f_teacher1' => 'Rosa Pérez']]);
        workIn($this->tenant);

        $this->actingAs($this->owner)
            ->getJson(route('tenant.surveys.fields.suggest', [$this->tenant, $this->survey, 'f_teacher1', 'q' => 'PEREZ']))
            ->assertOk()
            ->assertExactJson([['value' => 'Laura Pérez', 'label' => 'Laura Pérez']]);
    });

    it('searches the wildcards typed as themselves', function (string $typed): void {
        draftApplication($this->survey, ['field_values' => ['f_teacher1' => 'Laura Pérez']]);

        $this->actingAs($this->owner)
            ->getJson(route('tenant.surveys.fields.suggest', [$this->tenant, $this->survey, 'f_teacher1', 'q' => $typed]))
            ->assertOk()
            ->assertExactJson([]);
    })->with(['a percent sign' => ['%'], 'an underscore' => ['_']]);

    it('answers 403 to a viewer it is shared with and 404 on a survey of another company', function (): void {
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'user_id' => $viewer->id]);
        $other = surveysCompany();
        $alien = applicationsSurvey($other, ownerOf($other));

        $this->actingAs($viewer)->getJson(route('tenant.surveys.fields.suggest', [$this->tenant, $this->survey, 'f_teacher1']))->assertForbidden();
        $this->actingAs($this->owner)->getJson(route('tenant.surveys.fields.suggest', [$this->tenant, $alien, 'f_teacher1']))->assertNotFound();
    });
});
