<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\QueueInvitations;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Exceptions\ApplicationCannotLaunch;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Surveys\Support\ApplicationAudience;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Bus\PendingBatch;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

mutates(LaunchApplication::class, ApplicationAudience::class, ApplicationCannotLaunch::class, QueueInvitations::class, SendInvitations::class, SurveyInvitation::class, InvitationComposer::class, App\Modules\Surveys\Support\SendingStop::class, App\Modules\Surveys\Actions\OpenDueApplications::class);

/*
 * An application by roster invites the active people of its audience: the whole company, or its work centers and areas
 * (a person must be in one of the centers and one of the areas). Each invitation keeps, from the launch on, the coarse
 * group the person was invited in. An anonymous one with fewer people than its minimum per group never launches.
 */

/** A survey of `$tenant` in `$mode`, made by `$creator`, with a draft version holding a valid definition. */
function invitationsSurvey(Tenant $tenant, User $creator, SurveyMode $mode = SurveyMode::Anonymous): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $creator->id, 'mode' => $mode]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);

    return $survey;
}

/**
 * A draft by roster of `$survey`, from today (2027-03-01 in Mexico) to a week later, to the whole company unless `$overrides` say.
 *
 * @param  array<string, mixed>  $overrides
 */
function rosterApplication(Survey $survey, array $overrides = []): Application
{
    return Application::factory()->roster()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $survey->versions()->orderByDesc('number')->firstOrFail()->id,
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
        ...$overrides,
    ]);
}

/**
 * `$count` active people of `$tenant` in `$center` and `$area`.
 *
 * @param  array<string, mixed>  $attributes
 * @return Illuminate\Support\Collection<int, Employee>
 */
function surveyInvitedPeople(Tenant $tenant, WorkCenter $center, Area $area, int $count, array $attributes = []): Illuminate\Support\Collection
{
    return Employee::factory()->count($count)->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'area_id' => $area->id, ...$attributes]);
}

/**
 * The jobs of the one batch that was queued.
 *
 * @return list<SendInvitations>
 */
function surveyBatchJobs(): array
{
    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs): bool {
        $jobs = $batch->jobs->all();

        return true;
    });

    return $jobs;
}

/**
 * The link of each email sent, by address.
 *
 * @return array<string, string>
 */
function surveyLinksSent(): array
{
    $links = [];
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable) use (&$links): bool {
        $links[(string) $notifiable->routes['mail']] = (string) $mail->toMail($notifiable)->actionUrl;

        return true;
    });

    return $links;
}

beforeEach(function (): void {
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    // 03:00 UTC of the 2nd is still the 1st in Mexico: «today» is 2027-03-01 everywhere below unless a test travels.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
    workIn($this->tenant);
    $this->plant = WorkCenter::factory()->for($this->tenant)->create();
    $this->area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    $this->survey = invitationsSurvey($this->tenant, $this->owner);
});

describe('launching by roster', function (): void {
    it('invites every active person of the company, once, keeping the group each was invited in', function (): void {
        $office = WorkCenter::factory()->for($this->tenant)->create();
        $sales = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $veteran = surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1, ['hired_on' => '2024-01-10', 'seniority_on' => '2018-03-01'])->sole();
        $newcomer = surveyInvitedPeople($this->tenant, $office, $sales, 1, ['hired_on' => '2026-03-02'])->sole();
        $undated = surveyInvitedPeople($this->tenant, $this->plant, $sales, 1, ['hired_on' => null])->sole();
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 3);
        Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->area->id]);
        Employee::factory()->create();
        $application = rosterApplication($this->survey, ['opens_on' => '2027-03-02']);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Scheduled)
            ->and(Invitation::query()->where('application_id', $application->id)->count())->toBe(6);
        $of = fn (Employee $person): Invitation => Invitation::query()->where('employee_id', $person->id)->sole();
        // The seniority the company recognizes (nine years) comes before the hire date (three).
        expect($of($veteran)->only(['work_center_id', 'area_id', 'tenure_band']))->toBe(['work_center_id' => $this->plant->id, 'area_id' => $this->area->id, 'tenure_band' => '6plus'])
            // A year tomorrow: under one in Mexico, where it is still the 1st, though UTC is on the 2nd.
            ->and($of($newcomer)->only(['work_center_id', 'area_id', 'tenure_band']))->toBe(['work_center_id' => $office->id, 'area_id' => $sales->id, 'tenure_band' => 'lt1'])
            ->and($of($undated)->tenure_band)->toBeNull();
        expect(Invitation::query()->get()->every(fn (Invitation $invitation): bool => $invitation->tenant_id === $this->tenant->id
            && $invitation->token_hash === null && $invitation->invitation_status === null && $invitation->invited_at === null
            && ! $invitation->answered && ! $invitation->cancelled))->toBeTrue();
    });

    it('invites only who is in one of its work centers and one of its areas', function (): void {
        $office = WorkCenter::factory()->for($this->tenant)->create();
        $store = WorkCenter::factory()->for($this->tenant)->create();
        $sales = Area::factory()->create(['tenant_id' => $this->tenant->id]);
        $plantArea = surveyInvitedPeople($this->tenant, $this->plant, $this->area, 2);
        $plantSales = surveyInvitedPeople($this->tenant, $this->plant, $sales, 2);
        $officeArea = surveyInvitedPeople($this->tenant, $office, $this->area, 2);
        $storeArea = surveyInvitedPeople($this->tenant, $store, $this->area, 2);
        $invited = fn (array $audience): array => (function () use ($audience): array {
            Invitation::query()->delete();
            $application = rosterApplication($this->survey, ['opens_on' => '2027-03-02', 'audience' => $audience]);
            // The minimum is not what this test is about.
            $this->survey->update(['mode' => SurveyMode::Identified]);
            resolve(LaunchApplication::class)->handle($application);

            return Invitation::query()->where('application_id', $application->id)->pluck('employee_id')->sort()->values()->all();
        })();
        $ids = fn (Illuminate\Support\Collection ...$groups): array => collect($groups)->flatten()->pluck('id')->sort()->values()->all();

        expect($invited(['work_center_ids' => [$this->plant->id, $office->id], 'area_ids' => []]))->toBe($ids($plantArea, $plantSales, $officeArea))
            ->and($invited(['work_center_ids' => [], 'area_ids' => [$sales->id]]))->toBe($ids($plantSales))
            ->and($invited(['work_center_ids' => [$this->plant->id, $store->id], 'area_ids' => [$this->area->id]]))->toBe($ids($plantArea, $storeArea));
    });

    it('launches an anonymous one with exactly as many people as its minimum per group', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        $application = rosterApplication($this->survey);

        $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))->assertRedirect();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and($application->min_group)->toBe(5);
    });

    it('refuses an anonymous one with one person fewer than its minimum, and leaves everything as it was', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 4);
        // Who left is not in the audience, though they are on file.
        Employee::factory()->deactivated()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->plant->id, 'area_id' => $this->area->id]);
        $application = rosterApplication($this->survey);

        $this->actingAs($this->owner)
            ->postJson(route('tenant.surveys.applications.launch', [$this->tenant, $this->survey, $application]))
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['audience' => 'La audiencia tiene 4 personas activas y esta encuesta anónima necesita al menos 5 para lanzarse.']);

        $application->refresh();
        expect($application->status)->toBe(ApplicationStatus::Draft)
            ->and($application->min_group)->toBeNull()
            ->and($application->version->frozen_at)->toBeNull()
            ->and($this->survey->refresh()->mode_locked_at)->toBeNull()
            ->and(Invitation::query()->count())->toBe(0);
    });

    it('says one person in the singular', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1);

        expect(fn () => resolve(LaunchApplication::class)->handle(rosterApplication($this->survey)))
            ->toThrow(ApplicationCannotLaunch::class, 'La audiencia tiene 1 persona activa y esta encuesta anónima necesita al menos 5 para lanzarse.');
    });

    it('counts against the minimum of the company at launch', function (): void {
        resolve(App\Modules\Tenancy\Actions\SetGroupMinimum::class)->handle($this->tenant, 3);
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 3);

        expect(resolve(LaunchApplication::class)->handle(rosterApplication($this->survey))->min_group)->toBe(3);
    });

    it('launches an identified one with fewer people than the minimum, but not with nobody', function (): void {
        $this->survey->update(['mode' => SurveyMode::Identified]);
        $empty = rosterApplication($this->survey);

        expect(fn () => resolve(LaunchApplication::class)->handle($empty))->toThrow(ApplicationCannotLaunch::class, ApplicationCannotLaunch::NO_PEOPLE)
            ->and($empty->refresh()->status)->toBe(ApplicationStatus::Draft);

        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1);
        resolve(LaunchApplication::class)->handle($empty);

        expect($empty->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and(Invitation::query()->count())->toBe(1);
    });

    it('refuses an anonymous one with nobody in it as having nobody', function (): void {
        expect(fn () => resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['audience' => ['work_center_ids' => [$this->plant->id], 'area_ids' => []]])))
            ->toThrow(ApplicationCannotLaunch::class, ApplicationCannotLaunch::NO_PEOPLE);
    });

    it('invites nobody by an open link', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 6);
        Bus::fake();
        $application = Application::factory()->openLink()->create([
            'tenant_id' => $this->tenant->id,
            'survey_id' => $this->survey->id,
            'version_id' => $this->survey->versions()->sole()->id,
            'opens_on' => '2027-03-01',
            'closes_on' => '2027-03-08',
            'field_values' => ['f_course01' => 'Seguridad en almacén'],
        ]);

        resolve(LaunchApplication::class)->handle($application);

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and(Invitation::query()->count())->toBe(0);
        Bus::assertNothingBatched();
    });
});

describe('sending the links', function (): void {
    /** An open application by roster launched to `$people` people of the plant, its links not sent yet; returns its batch. */
    beforeEach(function (): void {
        $this->launch = function (int $people): array {
            surveyInvitedPeople($this->tenant, $this->plant, $this->area, $people);
            Bus::fake();
            $application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));

            return [$application, surveyBatchJobs()];
        };
    });

    it('sends nothing while the request that launches runs: the emails wait in jobs of 50', function (): void {
        Log::spy();
        [$application, $jobs] = ($this->launch)(51);

        Notification::assertNothingSent();
        expect($jobs)->toHaveCount(2)
            ->and(count($jobs[0]->invitationIds))->toBe(50)
            ->and(count($jobs[1]->invitationIds))->toBe(1)
            ->and($jobs[0]->applicationId)->toBe($application->id)
            ->and($jobs[0]->invitationBatch)->toBe($jobs[1]->invitationBatch)
            ->and(Invitation::query()->where('invitation_status', InvitationStatus::Queued)->where('invitation_batch', $jobs[0]->invitationBatch)->count())->toBe(51);
        Log::shouldHaveReceived('info')->with('surveys.invitations_queued', ['application_id' => $application->id, 'queued' => 51, 'unreachable' => 0, 'by_whatsapp' => 0])->once();
    });

    it('queues nothing until the launch commits', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();

        Illuminate\Support\Facades\DB::transaction(function (): void {
            resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));
            Bus::assertNothingBatched();
        });

        Bus::assertBatchCount(1);
    });

    it('holds the mail before it queues anything: what does not fit launches nothing and says how many are missing', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        // One without a channel holds nothing.
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1, ['email' => null, 'mobile' => null]);
        withMailQuota($this->tenant, 4);
        Bus::fake();
        $application = rosterApplication($this->survey);

        expect(fn () => resolve(LaunchApplication::class)->handle($application))->toThrow(App\Modules\Billing\Exceptions\MailQuotaExceeded::class, 'faltan 1');

        expect($application->refresh()->status)->toBe(ApplicationStatus::Draft)
            ->and(Invitation::query()->count())->toBe(0);
        Bus::assertNothingBatched();

        // Exactly as many as it holds.
        config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 5]);
        resolve(LaunchApplication::class)->handle($application);
        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
    });

    it('emails each person their own link, keeps only its hash and logs how many went out', function (): void {
        [$application, $jobs] = ($this->launch)(6);
        Log::spy();

        $jobs[0]->handle();

        $links = surveyLinksSent();
        expect($links)->toHaveCount(6);
        foreach (Invitation::query()->get() as $invitation) {
            $email = (string) Employee::query()->findOrFail($invitation->employee_id)->email;
            $token = $invitation->surveyToken();
            expect($links[$email])->toBe(route('surveys.respond.show', $token))
                ->and($invitation->token_hash)->toBe(Invitation::hashToken($token))
                ->and($invitation->token_version)->toBe(0)
                ->and($invitation->invitation_status)->toBe(InvitationStatus::Sent)
                ->and($invitation->invited_via)->toBe('mail')
                ->and($invitation->invited_at?->toIso8601String())->toBe('2027-03-02T03:00:00+00:00');
        }
        Log::shouldHaveReceived('info')->with('surveys.invitations_sent', ['application_id' => $application->id, 'sent' => 6, 'skipped_reminders' => 0])->once();
    });

    it('sends once even when the job runs again', function (): void {
        [, $jobs] = ($this->launch)(6);

        $jobs[0]->handle();
        $jobs[0]->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 6);
    });

    it('keeps the same link when a send fails and the job tries again, and the retry is still the invitation', function (): void {
        [, $jobs] = ($this->launch)(5);
        Notification::swap(new class extends Illuminate\Support\Testing\Fakes\NotificationFake
        {
            public function send($notifiables, $notification): void
            {
                throw new RuntimeException('smtp down');
            }
        });

        expect(fn () => $jobs[0]->handle())->toThrow(RuntimeException::class);
        // The send that failed is the first one: only its hash was written.
        $first = Invitation::query()->whereNotNull('token_hash')->sole();
        $hash = $first->token_hash;
        expect($hash)->toBe(Invitation::hashToken($first->surveyToken()))
            ->and($first->invited_at)->toBeNull()
            ->and($first->invitation_status)->toBe(InvitationStatus::Queued);

        Notification::swap(new Illuminate\Support\Testing\Fakes\NotificationFake);
        $jobs[0]->handle();

        expect($first->refresh()->token_hash)->toBe($hash)
            ->and($first->token_version)->toBe(0)
            ->and($first->invitation_status)->toBe(InvitationStatus::Sent);
        // Not a reminder: the first send never reached the person.
        Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool => $mail->toMail($notifiable)->subject === "{$this->tenant->trade_name} le invita a contestar una encuesta");
    });

    it('reaches each person by one channel only: the mail when the company puts it first', function (): void {
        [, $jobs] = ($this->launch)(5);

        $jobs[0]->handle();

        Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool {
            expect(array_keys($notifiable->routes))->toBe(['mail'])->and($channels)->toBe(['mail']);

            return true;
        });
    });

    it('marks whoever has no channel as unreachable at once, and still sends to the rest', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1, ['email' => null, 'mobile' => null]);
        [, $jobs] = ($this->launch)(5);

        expect(Invitation::query()->get()->countBy(fn (Invitation $invitation): string => $invitation->invitation_status->value ?? 'none')->all())->toEqual(['queued' => 5, 'unreachable' => 1]);
        $jobs[0]->handle();
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 5);
    });

    it('queues in the same batch whoever the company reaches first by WhatsApp, held from its WhatsApp quota, and sends them there', function (): void {
        config(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 1]);
        [, $account] = paidCompany();
        planFor($account, [], $this->tenant);
        // The company puts WhatsApp first: whoever has a phone is reached there.
        $this->app->instance(App\Modules\Messaging\Contracts\ChannelPicker::class, new class implements App\Modules\Messaging\Contracts\ChannelPicker
        {
            public function route(?string $email, ?string $mobile, bool $whatsAppAllowed = true, ?App\Modules\Tenancy\Data\NoticeTopic $topic = null): array
            {
                return match (true) {
                    $whatsAppAllowed && $mobile !== null => ['whatsapp' => $mobile],
                    $email !== null => ['mail' => $email],
                    default => [],
                };
            }
        });
        $byWhatsApp = surveyInvitedPeople($this->tenant, $this->plant, $this->area, 1)->sole();
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 4, ['mobile' => null]);
        Log::spy();
        [$application, $jobs] = ($this->launch)(0);

        $waiting = Invitation::query()->where('employee_id', $byWhatsApp->id)->sole();
        expect($waiting->invitation_status)->toBe(InvitationStatus::Queued)
            ->and($jobs)->toHaveCount(1)
            ->and($jobs[0]->invitationIds)->toContain($waiting->id)
            ->and((int) App\Modules\Billing\Models\UsageCounter::query()->where('meter', 'whatsapp')->sum('reserved'))->toBe(1);
        Log::shouldHaveReceived('info')->with('surveys.invitations_queued', ['application_id' => $application->id, 'queued' => 5, 'unreachable' => 0, 'by_whatsapp' => 1])->once();
        $jobs[0]->handle();
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 5);
        Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $message, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['whatsapp'] && $notifiable->routes === ['whatsapp' => $byWhatsApp->mobile]);
        expect($waiting->refresh()->invited_via)->toBe('whatsapp')->and($waiting->token_hash)->toBe(Invitation::hashToken($waiting->surveyToken()));
    });

    it('leaves to a newer batch whoever it queued again', function (): void {
        [, $jobs] = ($this->launch)(6);
        Invitation::query()->limit(2)->update(['invitation_batch' => (string) Illuminate\Support\Str::uuid()]);

        $jobs[0]->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 4);
    });

    it('waits for the next minute when the emails per minute are used up', function (): void {
        config(['campaigns.invitations_per_minute' => 3]);
        [, $jobs] = ($this->launch)(6);
        $jobs[0]->withFakeQueueInteractions();

        $jobs[0]->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 3);
        $jobs[0]->assertReleased();
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Sent)->count())->toBe(3);
    });

    it('marks as failed whoever was still waiting when it gives up, logging only the class of the error', function (): void {
        [$application, $jobs] = ($this->launch)(6);
        Invitation::query()->limit(2)->update(['invitation_status' => InvitationStatus::Sent]);
        Log::spy();

        $jobs[0]->failed(new RuntimeException('550 ana@acme.mx rejected'));

        expect(Invitation::query()->get()->countBy(fn (Invitation $invitation): string => $invitation->invitation_status->value ?? 'none')->all())->toEqual(['sent' => 2, 'failed' => 4]);
        Log::shouldHaveReceived('warning')->with('surveys.invitations_failed', ['application_id' => $application->id, 'failed' => 4, 'exception' => RuntimeException::class])->once();
    });

    it('retries as the NOM-035 invitations do, in the same bucket of emails per minute', function (): void {
        $job = new SendInvitations((string) Illuminate\Support\Str::uuid(), (string) Illuminate\Support\Str::uuid(), []);

        expect($job->maxExceptions)->toBe(3)
            ->and($job->backoff())->toBe([10, 60, 300])
            ->and($job->retryUntil()->toIso8601String())->toBe('2027-03-03T03:00:00+00:00');
    });

    it('does nothing for an application that no longer exists', function (): void {
        (new SendInvitations((string) Illuminate\Support\Str::uuid(), (string) Illuminate\Support\Str::uuid(), [(string) Illuminate\Support\Str::uuid()]))->handle();

        Notification::assertNothingSent();
    });
});

describe('the email', function (): void {
    /** The email to Ana of a survey of «Autopartes del Bajío» whose last day is the 4th, as it renders. */
    beforeEach(function (): void {
        $this->mail = fn (bool $reminder, SurveyMode $mode = SurveyMode::Anonymous, int $minGroup = 5, string $closesOn = '2027-03-04'): Illuminate\Notifications\Messages\MailMessage => (new SurveyInvitation($reminder, 'tok', 'Ana', new App\Modules\Tenancy\Data\CompanySummary('t', 'Autopartes del Bajío', 'autopartes', false), 'rh@acme.mx', CarbonImmutable::parse($closesOn), $mode, $minGroup))
            ->toMail(new AnonymousNotifiable);
    });

    it('never names the survey, the application nor any of its questions', function (): void {
        [, $jobs] = (function (): array {
            surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
            Bus::fake();
            $this->survey->update(['name' => 'Evaluación del instructor Laura']);
            resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['name' => 'Seguridad en almacén · Monterrey']));

            return [null, surveyBatchJobs()];
        })();

        $jobs[0]->handle();

        $titles = collect(validSurveyDefinition()['sections'])->flatMap(fn (array $section): array => [$section['title'], ...array_column($section['questions'], 'title')])->filter()->all();
        Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable) use ($titles): bool {
            $message = $mail->toMail($notifiable);
            $text = $message->subject.(string) $message->render();
            expect($text)->not->toContain('Evaluación del instructor')->not->toContain('Seguridad en almacén')->not->toContain('Monterrey');
            foreach ($titles as $title) {
                expect($text)->not->toContain(e($title))->not->toContain($title);
            }

            return true;
        });
    });

    it('writes the invitation in «usted», with the minimum of the group and no promise of secrecy', function (): void {
        $message = ($this->mail)(false);
        $html = (string) $message->render();

        expect($message->subject)->toBe('Autopartes del Bajío le invita a contestar una encuesta')
            ->and($message->actionText)->toBe('Contestar la encuesta')
            ->and($message->actionUrl)->toBe(route('surveys.respond.show', 'tok'))
            ->and($html)->toContain('Hola, Ana:')
            ->toContain('El sistema no guarda quién contestó qué y solo muestra resultados de grupos de 5 personas o más.')
            ->toContain('4 de marzo')
            ->toContain('rh@acme.mx')
            ->not->toMatch('/anónim|nadie sabr/iu');
    });

    it('promises nothing with no minimum: the warning of every tool instead', function (): void {
        $html = (string) ($this->mail)(false, SurveyMode::Anonymous, 1)->render();

        expect($html)->toContain(e(trans_choice('group-minimum.notice', 1)))
            ->not->toContain('solo muestra resultados de grupos');
    });

    it('says plainly that an identified survey keeps the name', function (bool $reminder): void {
        $html = (string) ($this->mail)($reminder, SurveyMode::Identified)->render();

        expect($html)->toContain('Esta encuesta no es anónima: Autopartes del Bajío verá sus respuestas con su nombre.')
            ->not->toContain('no guarda quién contestó qué');
    })->with([false, true]);

    it('reminds with the last day up front, and today on the last day', function (): void {
        $reminder = ($this->mail)(true);

        expect($reminder->subject)->toBe('Tiene hasta el jueves 4 de marzo para contestar la encuesta')
            ->and((string) $reminder->render())->toContain('Tiene hasta el jueves 4 de marzo para contestar la encuesta')
            ->toContain('El sistema no guarda quién contestó qué y solo muestra resultados de grupos de 5 personas o más.')
            ->and(($this->mail)(true, SurveyMode::Anonymous, 5, '2027-03-01')->subject)->toBe('Hoy es su último día para contestar la encuesta')
            // The 2nd in UTC is still the 1st in Mexico: tomorrow is not the last day yet.
            ->and(($this->mail)(true, SurveyMode::Anonymous, 5, '2027-03-02')->subject)->toBe('Tiene hasta el martes 2 de marzo para contestar la encuesta');
    });

    it('reaches only by the routes it was given, and counts against the campaign mail', function (): void {
        $notification = new SurveyInvitation(false, 'tok', 'Ana', new App\Modules\Tenancy\Data\CompanySummary('t', 'A', 'a', false), null, CarbonImmutable::parse('2027-03-04'), SurveyMode::Anonymous, 5);

        expect($notification->via(Notification::route('mail', 'a@b.mx')))->toBe(['mail'])
            ->and($notification->via(new User))->toBe([])
            ->and($notification->mailBag())->toBe(App\Modules\Billing\Contracts\MailBag::CAMPAIGN);
    });

    it('ends with the person\'s entrance, which carries no credential', function (): void {
        [, $jobs] = (function (): array {
            surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
            Bus::fake();
            resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));

            return [null, surveyBatchJobs()];
        })();

        $jobs[0]->handle();

        Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool {
            expect((string) $mail->toMail($notifiable)->render())->toContain('href="'.rtrim(config()->string('app.url'), '/').'/me/'.$this->tenant->slug.'"');

            return true;
        });
    });
});

describe('what a job checks on every attempt', function (): void {
    /** An open application by roster launched to five people of the plant; returns it and its only job. */
    beforeEach(function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $this->application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));
        $this->job = surveyBatchJobs()[0];
    });

    it('sends nothing once the application is closed by hand with the job still in the queue, and the links die', function (): void {
        resolve(App\Modules\Surveys\Actions\CloseApplication::class)->handle($this->application);

        $this->job->handle();

        Notification::assertNothingSent();
        expect(Invitation::query()->get()->every(fn (Invitation $invitation): bool => $invitation->cancelled && $invitation->token_hash === null))->toBeTrue();
    });

    it('sends nothing to an application that is not open, though nobody was cancelled, and marks who waited as failed', function (ApplicationStatus $status): void {
        $this->application->update(['status' => $status]);
        Log::spy();

        $this->job->handle();

        Notification::assertNothingSent();
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->whereNull('token_hash')->count())->toBe(5);
        Log::shouldHaveReceived('warning')->with('surveys.invitations_failed', ['application_id' => $this->application->id, 'failed' => 5, 'exception' => null])->once();
    })->with([ApplicationStatus::Closed, ApplicationStatus::Scheduled]);

    it('still sends on its last day in Mexico, and nothing from 00:00 after it', function (): void {
        $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));
        $this->job->withFakeQueueInteractions();
        config(['campaigns.invitations_per_minute' => 2]);
        $this->job->handle();
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 2);

        $this->travelTo(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC'));
        RateLimiter::clear('survey-invitations');
        $this->job->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 2);
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->count())->toBe(3);
    });

    it('skips whoever was cancelled after the job was queued', function (): void {
        $gone = Invitation::query()->orderBy('id')->firstOrFail();
        $gone->update(['cancelled' => true]);

        $this->job->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 4);
        expect($gone->refresh()->token_hash)->toBeNull()
            ->and($gone->invitation_status)->toBe(InvitationStatus::Queued);
    });

    it('sends nothing while the company is suspended', function (): void {
        $this->tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]);

        $this->job->handle();

        Notification::assertNothingSent();
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->count())->toBe(5);
    });

    it('sends nothing once the company lost the module', function (): void {
        resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($this->tenant, 'custom_surveys', 'Fin del piloto', superadmin());

        $this->job->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 0);
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->count())->toBe(5);
    });
});

describe('opening on its day', function (): void {
    it('queues the links of a scheduled application when it opens at 00:00 of its first day in Mexico, and not before', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['opens_on' => '2027-03-02']));
        Bus::assertNothingBatched();

        $this->travelTo(CarbonImmutable::parse('2027-03-02 05:59:59', 'UTC'));
        $this->artisan('surveys:open-due')->assertSuccessful();
        Bus::assertNothingBatched();
        expect(Invitation::query()->whereNull('invitation_status')->count())->toBe(5);

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->assertSuccessful();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
        $jobs = surveyBatchJobs();
        expect($jobs)->toHaveCount(1)
            ->and($jobs[0]->applicationId)->toBe($application->id)
            ->and(Invitation::query()->where('invitation_status', InvitationStatus::Queued)->count())->toBe(5);
        $jobs[0]->handle();
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 5);
    });

    it('queues nobody when what opens is an open link', function (): void {
        Bus::fake();
        Application::factory()->openLink()->create([
            'tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'version_id' => $this->survey->versions()->sole()->id,
            'status' => ApplicationStatus::Scheduled, 'min_group' => 5, 'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08',
        ]);

        $this->artisan('surveys:open-due')->assertSuccessful();

        expect(Application::query()->sole()->status)->toBe(ApplicationStatus::Open);
        Bus::assertNothingBatched();
    });

    it('opens on its day though the mail does not fit, marking who waited as failed so a reminder reaches them later', function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['opens_on' => '2027-03-02']));
        withMailQuota($this->tenant, 4);
        Log::spy();

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->assertSuccessful();

        expect($application->refresh()->status)->toBe(ApplicationStatus::Open)
            ->and(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->whereNull('token_hash')->count())->toBe(5);
        Bus::assertNothingBatched();
        Log::shouldHaveReceived('warning')->with('surveys.invitations_failed', ['application_id' => $application->id, 'failed' => 5, 'reason' => 'mail_quota'])->once();
    });
});

describe('who the job cannot reach by mail when it runs', function (): void {
    beforeEach(function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $this->application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));
        $this->job = surveyBatchJobs()[0];
    });

    it('leaves as sent, with their link, whoever a reminder finds reachable only by WhatsApp', function (): void {
        $this->job->handle();
        Bus::fake();
        resolve(App\Modules\Surveys\Actions\RemindPending::class)->handle($this->application);
        $reminder = surveyBatchJobs()[0];
        $hashes = Invitation::query()->orderBy('id')->pluck('token_hash', 'id')->all();
        Notification::fake();
        $this->app->instance(App\Modules\Messaging\Contracts\ChannelPicker::class, new class implements App\Modules\Messaging\Contracts\ChannelPicker
        {
            public function route(?string $email, ?string $mobile, bool $whatsAppAllowed = true, ?App\Modules\Tenancy\Data\NoticeTopic $topic = null): array
            {
                return $whatsAppAllowed && $mobile !== null ? ['whatsapp' => $mobile] : [];
            }
        });
        Log::spy();

        $reminder->handle();

        Notification::assertNothingSent();
        expect(Invitation::query()->where('invitation_status', InvitationStatus::Sent)->count())->toBe(5)
            ->and(Invitation::query()->orderBy('id')->pluck('token_hash', 'id')->all())->toBe($hashes);
        Log::shouldHaveReceived('info')->with('surveys.invitations_sent', ['application_id' => $this->application->id, 'sent' => 0, 'skipped_reminders' => 5])->once();
    });

    it('marks as unreachable whoever lost every channel or left the roster after being queued, and still sends to the rest', function (): void {
        [$lost, $unplaced] = Invitation::query()->orderBy('id')->limit(2)->get()->all();
        Employee::query()->whereKey($lost->employee_id)->update(['email' => null, 'mobile' => null]);
        // The roster only gives the people a company tool can place: one left without an area is not among them.
        Employee::query()->whereKey($unplaced->employee_id)->update(['area_id' => null]);

        $this->job->handle();

        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 3);
        expect($lost->refresh()->invitation_status)->toBe(InvitationStatus::Unreachable)
            ->and($unplaced->refresh()->invitation_status)->toBe(InvitationStatus::Unreachable)
            ->and($lost->token_hash)->toBeNull();
    });

    it('logs as sent only the links that went out', function (): void {
        $lost = Invitation::query()->orderBy('id')->firstOrFail();
        Employee::query()->whereKey($lost->employee_id)->update(['email' => null, 'mobile' => null]);
        Log::spy();

        $this->job->handle();

        Log::shouldHaveReceived('info')->with('surveys.invitations_sent', ['application_id' => $this->application->id, 'sent' => 4, 'skipped_reminders' => 0])->once();
    });
});

describe('opening in a company that may not send', function (): void {
    beforeEach(function (): void {
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $this->application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey, ['opens_on' => '2027-03-02']));
        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
    });

    it('leaves scheduled, with nothing queued, the application of a company that is blocked or lost the module, and logs it', function (Closure $stop, string $reason): void {
        $stop($this->tenant);
        Log::spy();

        $this->artisan('surveys:open-due')->expectsOutput('Aplicaciones abiertas: 0')->assertSuccessful();

        expect($this->application->refresh()->status)->toBe(ApplicationStatus::Scheduled)
            ->and(Invitation::query()->whereNull('invitation_status')->count())->toBe(5);
        Bus::assertNothingBatched();
        Log::shouldHaveReceived('info')->with('surveys.application_open_skipped', ['application_id' => $this->application->id, 'reason' => $reason])->once();
        Log::shouldNotHaveReceived('info', ['surveys.application_opened', Mockery::any()]);
    })->with([
        'suspended' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]), 'blocked'],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin()), 'module'],
    ]);

    it('holds no mail for a company that may not send', function (): void {
        withMailQuota($this->tenant, 5);
        $this->tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]);

        $this->artisan('surveys:open-due')->assertSuccessful();

        // Lifted, the whole quota is still there for the same five.
        $this->tenant->update(['restriction' => null, 'restriction_reason' => null, 'restricted_at' => null]);
        expect(resolve(App\Modules\Billing\Contracts\MailQuota::class)->tryReserve(5))->toBeTrue();
    });
});

describe('telling Notifications who was invited', function (): void {
    beforeEach(function (): void {
        Illuminate\Support\Facades\Event::fake([App\Modules\Surveys\Events\SurveyInvitationsSent::class]);
        surveyInvitedPeople($this->tenant, $this->plant, $this->area, 5);
        Bus::fake();
        $this->application = resolve(LaunchApplication::class)->handle(rosterApplication($this->survey));
        $this->job = surveyBatchJobs()[0];
        /** The ids of the people of the invitations in `$status`, sorted. */
        $this->peopleIn = fn (InvitationStatus $status): array => Invitation::query()->where('invitation_status', $status)->orderBy('employee_id')->pluck('employee_id')->all();
        /** @return list<list<string>> the people of each event raised, sorted */
        $this->raised = function (): array {
            $sends = [];
            Illuminate\Support\Facades\Event::assertDispatched(App\Modules\Surveys\Events\SurveyInvitationsSent::class, function (App\Modules\Surveys\Events\SurveyInvitationsSent $event) use (&$sends): bool {
                expect($event->tenantId)->toBe($this->tenant->id)->and($event->applicationId)->toBe($this->application->id);
                $ids = $event->employeeIds;
                sort($ids);
                $sends[] = $ids;

                return true;
            });

            return $sends;
        };
    });

    it('says once, with ids only, who the links went out to', function (): void {
        $this->job->handle();

        expect(($this->raised)())->toBe([($this->peopleIn)(InvitationStatus::Sent)])
            ->and(($this->raised)()[0])->toHaveCount(5);
    });

    it('leaves out whoever it could not reach', function (): void {
        $lost = Invitation::query()->orderBy('id')->firstOrFail();
        Employee::query()->whereKey($lost->employee_id)->update(['email' => null, 'mobile' => null]);

        $this->job->handle();

        expect(($this->raised)()[0])->toHaveCount(4)->not->toContain($lost->employee_id);
    });

    it('says who already got their link when it stops for the emails per minute', function (): void {
        config(['campaigns.invitations_per_minute' => 3]);
        $this->job->withFakeQueueInteractions();

        $this->job->handle();

        $this->job->assertReleased();
        expect(($this->raised)())->toBe([($this->peopleIn)(InvitationStatus::Sent)])
            ->and(($this->raised)()[0])->toHaveCount(3);
    });

    it('says who already got their link when a send fails midway', function (): void {
        Notification::swap(new class extends Illuminate\Support\Testing\Fakes\NotificationFake
        {
            private int $sends = 0;

            public function send($notifiables, $notification): void
            {
                if (++$this->sends === 3) {
                    throw new RuntimeException('smtp down');
                }
            }
        });

        expect(fn () => $this->job->handle())->toThrow(RuntimeException::class);

        expect(($this->raised)())->toBe([($this->peopleIn)(InvitationStatus::Sent)])
            ->and(($this->raised)()[0])->toHaveCount(2);
    });

    it('says nothing when nobody got a link', function (): void {
        Employee::query()->update(['email' => null, 'mobile' => null]);

        $this->job->handle();

        Illuminate\Support\Facades\Event::assertNotDispatched(App\Modules\Surveys\Events\SurveyInvitationsSent::class);
    });

    it('says it again for a reminder that went out, and not for one that found the person only by WhatsApp', function (): void {
        $this->job->handle();
        Bus::fake();
        resolve(App\Modules\Surveys\Actions\RemindPending::class)->handle($this->application);
        $reminder = surveyBatchJobs()[0];
        $whatsAppOnly = Invitation::query()->orderBy('id')->firstOrFail();
        $mobile = (string) Employee::query()->findOrFail($whatsAppOnly->employee_id)->mobile;
        $this->app->instance(App\Modules\Messaging\Contracts\ChannelPicker::class, new class($mobile) implements App\Modules\Messaging\Contracts\ChannelPicker
        {
            public function __construct(private string $onlyByWhatsApp) {}

            public function route(?string $email, ?string $mobile, bool $whatsAppAllowed = true, ?App\Modules\Tenancy\Data\NoticeTopic $topic = null): array
            {
                return $mobile === $this->onlyByWhatsApp ? ($whatsAppAllowed ? ['whatsapp' => $mobile] : []) : ['mail' => (string) $email];
            }
        });

        $reminder->handle();

        $sends = ($this->raised)();
        expect($sends)->toHaveCount(2)
            ->and($sends[1])->toHaveCount(4)->not->toContain($whatsAppOnly->employee_id);
    });
});
