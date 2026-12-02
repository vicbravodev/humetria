<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Http\Requests\AudienceCountRequest;
use App\Modules\Surveys\Models\AnonymousResponse;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\IdentifiedResponse;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\Crypt;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Surveys\Actions\UpdateDraftApplication::class, App\Modules\Surveys\Actions\DeleteDraftApplication::class, AudienceCountRequest::class);

/*
 * The pages of one application of a survey: the form of a new one and the page of one already made. Counts and states,
 * never an answer nor who gave it.
 */

/** A survey of `$tenant` made by `$creator`, with its version 1 holding `$definition`. */
function applicationSurvey(Tenant $tenant, User $creator, array $attributes = [], ?array $definition = null): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'name' => 'Satisfacción de capacitación', ...$attributes]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => $definition ?? validSurveyDefinition('required-field')]);

    return $survey;
}

/** An application of `$survey`, on its version 1, from the 3rd to the 5th of December. */
function pageApplication(Survey $survey, array $attributes = [], string $state = 'open'): Application
{
    return Application::factory()->{$state}()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $survey->versions()->sole()->id,
        'name' => 'Seguridad en almacén · 3 dic',
        'opens_on' => '2026-12-03',
        'closes_on' => '2026-12-05',
        ...$attributes,
    ]);
}

/** The page of `$application` as `$user` reads it. */
function applicationPage(User $user, Application $application): Illuminate\Testing\TestResponse
{
    return test()->actingAs($user)->get(route('tenant.surveys.applications.show', [$application->tenant_id === test()->tenant->id ? test()->tenant : $application->tenant_id, $application->survey_id, $application->id]));
}

beforeEach(function (): void {
    $this->tenant = surveysCompany();
    workIn($this->tenant);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00', 'America/Mexico_City'));
});

describe('the form of a new application', function (): void {
    it('offers the fields of the latest version, the required ones marked, and the minimums it will keep', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => validSurveyDefinition('required-field')]);

        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/new-application')
                ->where('survey', ['id' => $survey->id, 'name' => 'Satisfacción de capacitación', 'mode' => 'anonymous'])
                ->where('version', 2)
                ->where('fields', [
                    ['key' => 'f_course01', 'label' => 'Curso', 'required' => true],
                    ['key' => 'f_teacher1', 'label' => 'Instructor', 'required' => false],
                ])
                ->where('today', '2026-12-03')
                ->where('minGroup', 5)
                ->where('minRecommend', 30)
                ->where('minComments', 10));
    });

    it('is only for whoever manages the survey: 403 to who only sees it, 404 to who does not', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        App\Modules\Surveys\Models\SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);

        $this->actingAs($viewer)->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))->assertForbidden();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->get(route('tenant.surveys.applications.create', [$this->tenant, $survey->id]))->assertNotFound();
    });

    it('answers 404 for a survey of another company', function (): void {
        $other = surveysCompany();
        workIn($other);
        $theirs = applicationSurvey($other, memberOf($other, TenantRole::Hr));
        workIn($this->tenant);

        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.create', [$this->tenant, $theirs->id]))->assertNotFound();
    });
});

describe('the page of an application', function (): void {
    beforeEach(function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00', 'America/Mexico_City'));
    });

    it('shows an open link: its answers against the expected, its days, its link and its QR', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['field_values' => ['f_course01' => 'Montacargas'], 'expected_count' => 30])->fresh();
        $token = 'abcdefghijabcdefghijabcdefghijabcdefghij';
        $application->update(['entry' => 'open_link', 'public_token_hash' => hash('sha256', $token), 'public_token_encrypted' => Crypt::encryptString($token)]);
        AnonymousResponse::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);

        applicationPage($this->hr, $application)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/application')
                ->where('survey', ['id' => $survey->id, 'name' => 'Satisfacción de capacitación', 'mode' => 'anonymous'])
                ->where('application', [
                    'id' => $application->id,
                    'name' => 'Seguridad en almacén · 3 dic',
                    'entry' => 'open_link',
                    'status' => 'open',
                    'version' => 1,
                    'dates' => '3 al 5 de diciembre',
                    'closesOn' => '2026-12-05',
                    'closesText' => 'sábado 5 de diciembre',
                    'fields' => [['label' => 'Curso', 'value' => 'Montacargas']],
                    'minGroup' => 5,
                    'expected' => 30,
                ])
                ->where('participation', ['answered' => 3, 'invited' => null, 'reach' => null])
                ->where('time', ['day' => 2, 'days' => 3, 'left' => 2])
                ->where('openUrl', route('surveys.open.show', $token))
                ->where('qrUrl', route('tenant.surveys.applications.qr', [$this->tenant, $survey->id, $application->id]))
                ->where('kioskUrl', route('tenant.surveys.applications.kiosk', [$this->tenant, $survey->id, $application->id]))
                ->where('can', ['manage' => true, 'launch' => false, 'extend' => true, 'close' => true, 'remind' => false]));
    });

    it('offers modo tableta only to whoever manages an open link while it takes answers', function (string $state, array $attributes, Closure $who): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, $attributes, $state);
        $application->update(['entry' => 'open_link', 'public_token_encrypted' => Crypt::encryptString(str_repeat('a', 40))]);

        applicationPage($who($this), $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', null));
    })->with([
        'closed' => ['closed', ['opens_on' => '2026-11-20', 'closes_on' => '2026-11-22'], fn ($test): User => $test->hr],
        'its last day ended, before the clock closes it' => ['open', ['opens_on' => '2026-11-30', 'closes_on' => '2026-12-02'], fn ($test): User => $test->hr],
        'scheduled, before its first day' => ['scheduled', ['opens_on' => '2026-12-05', 'closes_on' => '2026-12-07'], fn ($test): User => $test->hr],
        'whoever only sees it' => ['open', [], fn ($test): User => memberWith($test->tenant, TenantRole::Hr, ['view-all-surveys'])],
    ]);

    it('hides modo tableta while a staff member works as the owner, who would be refused it', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);
        $application->update(['entry' => 'open_link', 'public_token_encrypted' => Crypt::encryptString(str_repeat('a', 40))]);

        $owner = ownerOf($this->tenant);
        applicationPage($owner, $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', fn (?string $url): bool => $url !== null));

        $this->withSession([App\Http\Impersonation::SESSION_KEY => superadmin()->id, App\Http\Impersonation::IMPERSONATED_KEY => $owner->id]);
        applicationPage($owner, $application)->assertOk()->assertInertia(fn (Assert $page) => $page->where('kioskUrl', null));
    });

    it('keeps modo tableta shut, and says why, for a session that signed in with single sign-on', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);
        $application->update(['entry' => 'open_link', 'public_token_encrypted' => Crypt::encryptString(str_repeat('a', 40))]);

        $this->withSession(['sso.user_id' => $this->hr->id + 1000]);
        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', fn (?string $url): bool => $url !== null)->where('kioskNeedsPassword', false));

        $this->withSession(['sso.user_id' => $this->hr->id]);
        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', null)->where('kioskNeedsPassword', true));
    });

    it('says nothing of the password where modo tableta would not be offered anyway', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['opens_on' => '2026-11-20', 'closes_on' => '2026-11-22'], 'closed');
        $application->update(['entry' => 'open_link', 'public_token_encrypted' => Crypt::encryptString(str_repeat('a', 40))]);

        $this->withSession(['sso.user_id' => $this->hr->id]);
        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', null)->where('kioskNeedsPassword', false));
    });

    it('offers modo tableta for a scheduled open link from its first day, before the clock opens it', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, [], 'scheduled');
        $application->update(['entry' => 'open_link', 'public_token_encrypted' => Crypt::encryptString(str_repeat('a', 40))]);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('kioskUrl', route('tenant.surveys.applications.kiosk', [$this->tenant, $survey->id, $application->id])));
    });

    it('counts the named answers of an identified open link', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr, ['mode' => 'identified'], validSurveyDefinition('identified-every-extra'));
        $application = pageApplication($survey, [], 'open');
        $application->update(['entry' => 'open_link']);
        IdentifiedResponse::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'employee_id' => null, 'respondent_name' => 'Ana Ruiz']);

        $page = applicationPage($this->hr, $application);

        $page->assertInertia(fn (Assert $page) => $page
            ->where('survey.mode', 'identified')
            ->where('participation', ['answered' => 2, 'invited' => null, 'reach' => null]));
        expect(json_encode($page->viewData('page'), JSON_THROW_ON_ERROR))->not->toContain('Ana Ruiz');
    });

    it('still counts as invited who the close cancelled, never who was cancelled before it', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, [], 'open');
        Invitation::factory()->count(2)->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->cancelled()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        resolve(CloseApplication::class)->handle($application);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('application.status', 'closed')
            ->where('participation.answered', 2)
            ->where('participation.invited', 3));
    });

    it('counts who answered by roster against who was invited, never who', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, [], 'open');
        $invitations = Invitation::factory()->count(2)->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        Invitation::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'cancelled' => true]);
        AnonymousResponse::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'answers' => ['q_secret01' => 'Respuesta íntima']]);

        $page = applicationPage($this->hr, $application);

        $page->assertInertia(fn (Assert $page) => $page
            ->where('application.entry', 'roster')
            ->where('participation.answered', 2)
            ->where('participation.invited', 3)
            ->where('openUrl', null)
            ->where('qrUrl', null)
            ->where('can.remind', true));
        $props = json_encode($page->viewData('page'), JSON_THROW_ON_ERROR);
        expect($props)->not->toContain('Respuesta íntima')->not->toContain('q_secret01');
        foreach ($invitations as $invitation) {
            expect($props)->not->toContain($invitation->id)->not->toContain($invitation->employee_id);
        }
    });

    it('reads one day as one day, on its page and in the list of the survey', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-04']);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('application.dates', '4 de diciembre')
            ->where('time', ['day' => 1, 'days' => 1, 'left' => 1]));
        $this->actingAs($this->hr)->get(route('tenant.surveys.show', [$this->tenant, $survey->id]))
            ->assertInertia(fn (Assert $page) => $page->where('applications.data.0.dates', '4 de diciembre'));
    });

    it('offers to launch a draft, with no link nor days running yet', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['opens_on' => '2026-12-06', 'closes_on' => '2026-12-08'], 'roster');

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('application.status', 'draft')
            ->where('application.minGroup', 5)
            ->where('time', null)
            ->where('can', ['manage' => true, 'launch' => true, 'extend' => false, 'close' => false, 'remind' => false]));
    });

    it('takes nothing more from a closed one', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['opens_on' => '2026-11-20', 'closes_on' => '2026-11-22'], 'closed');

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('time', null)
            ->where('can', ['manage' => true, 'launch' => false, 'extend' => false, 'close' => false, 'remind' => false]));
    });

    it('lets whoever only sees the survey read it, and change nothing', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);

        applicationPage(memberWith($this->tenant, TenantRole::Hr, ['view-all-surveys']), $application)
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->where('can', ['manage' => false, 'launch' => false, 'extend' => false, 'close' => false, 'remind' => false]));
    });

    it('says whether its results can be read: an anonymous one once closed, an identified one from its launch', function (string $mode, string $state, bool $readable): void {
        $survey = applicationSurvey($this->tenant, $this->hr, ['mode' => $mode], $mode === 'identified' ? validSurveyDefinition('identified-every-extra') : null);
        $application = pageApplication($survey, ['opens_on' => '2026-11-20', 'closes_on' => '2026-12-05'], $state);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('resultsReadable', $readable));
    })->with([
        'anonymous draft' => ['anonymous', 'roster', false],
        'anonymous open' => ['anonymous', 'open', false],
        'anonymous closed' => ['anonymous', 'closed', true],
        'identified draft' => ['identified', 'roster', false],
        'identified scheduled' => ['identified', 'scheduled', true],
        'identified open' => ['identified', 'open', true],
    ]);

    it('answers 404 for a survey the person cannot see, an application of another survey or of another company', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);
        $otherSurvey = applicationSurvey($this->tenant, $this->hr);

        applicationPage(memberOf($this->tenant, TenantRole::Hr), $application)->assertNotFound();
        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.show', [$this->tenant, $otherSurvey->id, $application->id]))->assertNotFound();

        $other = surveysCompany();
        workIn($other);
        $theirs = pageApplication(applicationSurvey($other, memberOf($other, TenantRole::Hr)));
        workIn($this->tenant);
        $this->actingAs(ownerOf($this->tenant))->get(route('tenant.surveys.applications.show', [$this->tenant, $theirs->survey_id, $theirs->id]))->assertNotFound();
    });

    it('reads the page of a roster in the same queries for one invitation or many, by every channel', function (int $people): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['field_values' => ['f_course01' => 'Montacargas']]);
        Invitation::factory()->count($people)->answered()->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_via' => 'mail']);
        Invitation::factory()->count($people)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_via' => 'whatsapp']);
        AnonymousResponse::factory()->count($people)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id]);
        $this->actingAs($this->hr);
        $this->get(route('tenant.surveys.applications.show', [$this->tenant, $survey->id, $application->id]));

        $this->expectsDatabaseQueryCount(26);
        $this->get(route('tenant.surveys.applications.show', [$this->tenant, $survey->id, $application->id]))->assertOk();
    })->with([1, 8]);
});

describe('how the invitations of a roster went, by channel', function (): void {
    beforeEach(function (): void {
        $this->travelTo(CarbonImmutable::parse('2026-12-04 12:00', 'America/Mexico_City'));
    });

    it('asks Messaging for the messages of the application with its frozen minimum, and crosses who answered by channel', function (): void {
        $asked = [];
        $this->app->instance(App\Modules\Messaging\Contracts\DeliverySummary::class, new class($asked) implements App\Modules\Messaging\Contracts\DeliverySummary
        {
            public function __construct(private array &$asked) {}

            public function forSource(string $sourceType, string $sourceId, int $minimum): array
            {
                $this->asked[] = [$sourceType, $sourceId, $minimum];

                return [new App\Modules\Messaging\Data\ChannelDeliveryTally('mail', 12, 11, null, true)];
            }

            public function acceptedByTopicSince(CarbonImmutable $since): array
            {
                return [];
            }
        });
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['min_group' => 6]);
        $make = fn (int $count, string $via, bool $answered) => Invitation::factory()->count($count)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_via' => $via, 'answered' => $answered]);
        $make(6, 'mail', true);
        $make(6, 'mail', false);
        $make(7, 'whatsapp', true);
        $make(6, 'whatsapp', false);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('participation.reach', [
            'channels' => [['channel' => 'mail', 'total' => 12, 'delivered' => 11, 'undelivered' => null, 'undeliveredBelowMinimum' => true]],
            'answeredByChannel' => [['channel' => 'mail', 'answered' => 6, 'unanswered' => 6], ['channel' => 'whatsapp', 'answered' => 7, 'unanswered' => 6]],
            'minGroup' => 6,
        ]));
        expect($asked)->toBe([[App\Modules\Messaging\Data\InvitationReference::SURVEY_APPLICATION, $application->id, 6]]);
    });

    it('shows how the messages of the application went, from what Messaging kept', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);
        App\Modules\Messaging\Models\Delivery::factory()->mail()->count(6)->create(['tenant_id' => $this->tenant->id, 'invitation_type' => App\Modules\Messaging\Data\InvitationReference::SURVEY_INVITATION_ANONYMOUS, 'source_type' => App\Modules\Messaging\Data\InvitationReference::SURVEY_APPLICATION, 'source_id' => $application->id, 'status' => App\Modules\Messaging\Enums\DeliveryStatus::Delivered]);
        App\Modules\Messaging\Models\Delivery::factory()->mail()->count(6)->create(['tenant_id' => $this->tenant->id, 'source_id' => $application->id]);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('participation.reach.channels', [['channel' => 'mail', 'total' => 6, 'delivered' => null, 'undelivered' => null, 'undeliveredBelowMinimum' => true]]));
    });

    it('hides the cross when any cell is under the minimum, so nobody is worked out by subtraction', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey);
        Invitation::factory()->count(5)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_via' => 'mail', 'answered' => true]);
        Invitation::factory()->count(4)->create(['tenant_id' => $this->tenant->id, 'application_id' => $application->id, 'invited_via' => 'mail']);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page
            ->where('participation.reach.answeredByChannel', null)
            ->where('participation.reach.channels', []));
    });

    it('has no reach by open link', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $application = pageApplication($survey, ['entry' => 'open_link']);

        applicationPage($this->hr, $application)->assertInertia(fn (Assert $page) => $page->where('participation', ['answered' => 0, 'invited' => null, 'reach' => null]));
    });
});

describe('where a new application leads', function (): void {
    /** What the form sends for an open link from today to the 5th, with its required course. */
    function newApplication(array $overrides = []): array
    {
        return ['name' => 'Seguridad en almacén', 'entry' => 'open_link', 'opens_on' => '2026-12-03', 'closes_on' => '2026-12-05', 'field_values' => ['f_course01' => 'Montacargas'], 'expected_count' => null, ...$overrides];
    }

    it('keeps a draft and opens its page', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr, [], validSurveyDefinition('required-field'));

        $response = $this->actingAs($this->hr)->post(route('tenant.surveys.applications.store', [$this->tenant, $survey->id]), newApplication());

        $application = Application::query()->sole();
        expect($application->status->value)->toBe('draft');
        $response->assertRedirect(route('tenant.surveys.applications.show', [$this->tenant, $survey->id, $application->id]));
    });

    it('launches it at once when asked, and opens its page', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr, [], validSurveyDefinition('required-field'));

        $response = $this->actingAs($this->hr)->post(route('tenant.surveys.applications.store', [$this->tenant, $survey->id]), newApplication(['launch' => true]));

        $application = Application::query()->sole();
        expect($application->status->value)->toBe('open')->and($application->public_token_hash)->not->toBeNull();
        $response->assertRedirect(route('tenant.surveys.applications.show', [$this->tenant, $survey->id, $application->id]));
    });

    it('locks the survey, then its version, before making an application, as launching does, and keeps working one after another', function (bool $launch): void {
        $survey = applicationSurvey($this->tenant, $this->hr, [], validSurveyDefinition('required-field'));
        $order = [];
        Illuminate\Support\Facades\DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$order): void {
            foreach (['"surveys"' => 'survey', '"survey_versions"' => 'version'] as $table => $name) {
                if (str_contains($query->sql, "from {$table}") && str_ends_with($query->sql, 'for update')) {
                    $order[] = $name;
                }
            }
            if (str_starts_with($query->sql, 'insert into "survey_applications"')) {
                $order[] = 'insert';
            }
        });

        foreach ([1, 2] as $i) {
            $this->actingAs($this->hr)->post(route('tenant.surveys.applications.store', [$this->tenant, $survey->id]), newApplication(['name' => "Aplicación {$i}", 'launch' => $launch]))->assertRedirect();
        }

        expect(Application::query()->count())->toBe(2)
            ->and(array_slice($order, 0, 3))->toBe(['survey', 'version', 'insert']);
    })->with(['draft' => [false], 'launched' => [true]]);

    it('leaves no draft behind when it cannot launch', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr, [], validSurveyDefinition('required-field'));

        $this->actingAs($this->hr)->postJson(route('tenant.surveys.applications.store', [$this->tenant, $survey->id]), newApplication(['launch' => true, 'entry' => 'roster', 'audience' => ['work_center_ids' => [], 'area_ids' => []]]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors('audience');

        expect(Application::query()->count())->toBe(0);
    });
});

describe('how many people a roster reaches', function (): void {
    it('counts the active people of the chosen centers and areas, or of the whole company, never who', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $plant = App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $this->tenant->id]);
        $store = App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $this->tenant->id]);
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $people = App\Modules\Organization\Models\Employee::factory()->count(3)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id, 'name' => 'Rosaura Pérez']);
        App\Modules\Organization\Models\Employee::factory()->count(2)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $store->id]);
        App\Modules\Organization\Models\Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id]);
        $count = fn (array $query) => $this->actingAs($this->hr)->getJson(route('tenant.surveys.audience', [$this->tenant, $survey->id, ...$query]));

        $count([])->assertOk()->assertExactJson(['people' => 5]);
        $count(['work_center_ids' => [$plant->id]])->assertExactJson(['people' => 3]);
        $count(['area_ids' => [$area->id]])->assertExactJson(['people' => 3]);
        $count(['work_center_ids' => [$store->id], 'area_ids' => [$area->id]])->assertExactJson(['people' => 0]);
        expect($count([])->getContent())->not->toContain('Rosaura')->not->toContain($people->first()->id);
    });

    it('is only for whoever manages the survey', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        App\Modules\Surveys\Models\SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);

        $this->actingAs($viewer)->getJson(route('tenant.surveys.audience', [$this->tenant, $survey->id]))->assertForbidden();
        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))->getJson(route('tenant.surveys.audience', [$this->tenant, $survey->id]))->assertNotFound();
        $this->actingAs($this->hr)->getJson(route('tenant.surveys.audience', [$this->tenant, $survey->id, 'work_center_ids' => ['nope']]))->assertUnprocessable();
    });
});

describe('a draft application', function (): void {
    it('opens the same form, filled in with what the draft keeps', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $center = App\Modules\Tenancy\Models\WorkCenter::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Planta Apodaca']);
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Almacén']);
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06', 'field_values' => ['f_course01' => 'Montacargas'], 'expected_count' => 12, 'audience' => ['work_center_ids' => [$center->id], 'area_ids' => [$area->id]]], 'roster');

        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.edit', [$this->tenant, $survey->id, $draft->id]))
            ->assertOk()
            ->assertInertia(fn (Assert $page) => $page->component('surveys/new-application')
                ->where('draft', [
                    'id' => $draft->id,
                    'name' => 'Seguridad en almacén · 3 dic',
                    'expected' => 12,
                    'opensOn' => '2026-12-04',
                    'closesOn' => '2026-12-06',
                    'entry' => 'roster',
                    'values' => ['f_course01' => 'Montacargas'],
                    'centers' => [['value' => $center->id, 'label' => 'Planta Apodaca']],
                    'areas' => [['value' => $area->id, 'label' => 'Almacén']],
                ]));
    });

    it('leaves out of the form a center or an area the company no longer has', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $area = App\Modules\Organization\Models\Area::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Almacén']);
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06', 'audience' => ['work_center_ids' => [(string) Illuminate\Support\Str::uuid()], 'area_ids' => [$area->id, (string) Illuminate\Support\Str::uuid()]]], 'roster');

        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.edit', [$this->tenant, $survey->id, $draft->id]))
            ->assertInertia(fn (Assert $page) => $page
                ->where('draft.centers', [])
                ->where('draft.areas', [['value' => $area->id, 'label' => 'Almacén']]));
    });

    it('opens the form of a draft in the same queries for few areas or many, from its own version only', function (int $areas): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $ids = App\Modules\Organization\Models\Area::factory()->count($areas)->create(['tenant_id' => $this->tenant->id])->pluck('id')->all();
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06', 'audience' => ['work_center_ids' => [], 'area_ids' => $ids]], 'roster');
        $survey->versions()->create(['tenant_id' => $this->tenant->id, 'number' => 2, 'definition' => ['sections' => [], 'fields' => [['key' => 'f_other001', 'label' => 'Otro', 'required' => false]]]]);
        $url = route('tenant.surveys.applications.edit', [$this->tenant, $survey->id, $draft->id]);
        $this->actingAs($this->hr)->get($url);

        $this->expectsDatabaseQueryCount(46);
        $this->get($url)->assertInertia(fn (Assert $page) => $page
            ->where('version', 1)
            ->where('fields', [['key' => 'f_course01', 'label' => 'Curso', 'required' => true], ['key' => 'f_teacher1', 'label' => 'Instructor', 'required' => false]]));
    })->with([1, 6]);

    it('saves the changes of a draft, and can launch it with them', function (bool $launch): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06', 'field_values' => ['f_course01' => 'Montacargas']], 'roster');

        $this->actingAs($this->hr)->put(route('tenant.surveys.applications.update', [$this->tenant, $survey->id, $draft->id]), newApplication(['name' => 'Nuevo nombre', 'opens_on' => '2026-12-03', 'closes_on' => '2026-12-09', 'expected_count' => 7, 'launch' => $launch]))
            ->assertRedirect(route('tenant.surveys.applications.show', [$this->tenant, $survey->id, $draft->id]));

        $draft->refresh();
        expect($draft->name)->toBe('Nuevo nombre')
            ->and($draft->entry->value)->toBe('open_link')
            ->and($draft->closes_on->toDateString())->toBe('2026-12-09')
            ->and($draft->expected_count)->toBe(7)
            ->and($draft->audience)->toBe([])
            ->and($draft->status->value)->toBe($launch ? 'open' : 'draft');
    })->with(['kept as a draft' => [false], 'launched' => [true]]);

    it('checks a change of a draft as it checks a new one', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06', 'field_values' => ['f_course01' => 'Montacargas']], 'roster');

        $this->actingAs($this->hr)->putJson(route('tenant.surveys.applications.update', [$this->tenant, $survey->id, $draft->id]), newApplication(['field_values' => []]))
            ->assertUnprocessable()->assertJsonValidationErrors('field_values.f_course01');
        $this->actingAs($this->hr)->putJson(route('tenant.surveys.applications.update', [$this->tenant, $survey->id, $draft->id]), newApplication(['opens_on' => '2026-12-01']))
            ->assertUnprocessable()->assertJsonValidationErrors('opens_on');
        expect($draft->refresh()->name)->toBe('Seguridad en almacén · 3 dic');
    });

    it('deletes a draft, with a log, and goes back to its survey', function (): void {
        Illuminate\Support\Facades\Log::spy();
        $survey = applicationSurvey($this->tenant, $this->hr);
        $draft = pageApplication($survey, [], 'roster');

        $this->actingAs($this->hr)->delete(route('tenant.surveys.applications.destroy', [$this->tenant, $survey->id, $draft->id]))
            ->assertRedirect(route('tenant.surveys.show', [$this->tenant, $survey->id]));

        expect(Application::query()->count())->toBe(0);
        Illuminate\Support\Facades\Log::shouldHaveReceived('info')->with('surveys.application_deleted', ['survey_id' => $survey->id, 'application_id' => $draft->id])->once();
    });

    it('logs the change of a draft', function (): void {
        Illuminate\Support\Facades\Log::spy();
        $survey = applicationSurvey($this->tenant, $this->hr);
        $draft = pageApplication($survey, ['opens_on' => '2026-12-04', 'closes_on' => '2026-12-06'], 'roster');

        $this->actingAs($this->hr)->put(route('tenant.surveys.applications.update', [$this->tenant, $survey->id, $draft->id]), newApplication());

        Illuminate\Support\Facades\Log::shouldHaveReceived('info')->with('surveys.application_updated', ['survey_id' => $survey->id, 'application_id' => $draft->id, 'entry' => 'open_link'])->once();
    });

    it('never changes nor deletes one that launched', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $open = pageApplication($survey);

        $this->actingAs($this->hr)->get(route('tenant.surveys.applications.edit', [$this->tenant, $survey->id, $open->id]))->assertNotFound();
        $this->actingAs($this->hr)->putJson(route('tenant.surveys.applications.update', [$this->tenant, $survey->id, $open->id]), newApplication())->assertUnprocessable()->assertJsonValidationErrors('status');
        $this->actingAs($this->hr)->deleteJson(route('tenant.surveys.applications.destroy', [$this->tenant, $survey->id, $open->id]))->assertUnprocessable()->assertJsonValidationErrors('status');
        expect($open->refresh()->name)->toBe('Seguridad en almacén · 3 dic');
    });

    it('is only for whoever manages the survey, and only in its own company', function (): void {
        $survey = applicationSurvey($this->tenant, $this->hr);
        $draft = pageApplication($survey, [], 'roster');
        $viewer = memberOf($this->tenant, TenantRole::Viewer);
        App\Modules\Surveys\Models\SurveyShare::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'user_id' => $viewer->id]);
        $args = [$this->tenant, $survey->id, $draft->id];

        $this->actingAs($viewer)->get(route('tenant.surveys.applications.edit', $args))->assertForbidden();
        $this->actingAs($viewer)->putJson(route('tenant.surveys.applications.update', $args), newApplication())->assertForbidden();
        $this->actingAs($viewer)->deleteJson(route('tenant.surveys.applications.destroy', $args))->assertForbidden();
        $stranger = memberOf($this->tenant, TenantRole::Hr);
        $this->actingAs($stranger)->deleteJson(route('tenant.surveys.applications.destroy', $args))->assertNotFound();
        $other = applicationSurvey($this->tenant, $this->hr);
        $this->actingAs($this->hr)->deleteJson(route('tenant.surveys.applications.destroy', [$this->tenant, $other->id, $draft->id]))->assertNotFound();
        expect(Application::query()->whereKey($draft->id)->exists())->toBeTrue();
    });
});
