<?php

declare(strict_types=1);

use App\Modules\Billing\Exceptions\WhatsAppQuotaExceeded;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Support\TemplateRegistry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\RemindPending;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Surveys\Support\SurveyInvitationLinks;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Messaging\DeliveryFactory;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Bus\PendingBatch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

mutates(InvitationComposer::class, SurveyInvitation::class, SurveyInvitationLinks::class, App\Modules\Surveys\Actions\QueueInvitations::class, SendInvitations::class);

/*
 * An invitation of an application by roster goes by WhatsApp when the company puts WhatsApp first and the person has a phone:
 * a template by mode that never names the survey, the personal link in its button. Messaging follows it by its invitation type.
 */

it('lets messaging_deliveries follow the two survey invitation types of an application, and nothing made up', function (string $type): void {
    $delivery = DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => InvitationReference::SURVEY_APPLICATION]);

    expect($delivery->invitation_type)->toBe($type)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => 'survey_invitation_other', 'source_type' => InvitationReference::SURVEY_APPLICATION])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => 'survey_other'])))->toThrow(QueryException::class);
})->with(['survey_invitation_anonymous', 'survey_invitation_identified']);

it('keeps the types of the other modules followed', function (): void {
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::WORKER_ACCESS_LINK, 'source_type' => InvitationReference::WORKER_ACCESS]);
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::ENGAGEMENT_INVITATION, 'source_type' => InvitationReference::ENGAGEMENT_SURVEY]);

    expect(App\Modules\Messaging\Models\Delivery::query()->count())->toBe(2);
});

beforeEach(function (): void {
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    // 03:00 UTC of the 2nd is still the 1st in Mexico: the application runs from 2027-03-01 to 2027-03-08.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
});

/** A survey of `$tenant` in `$mode` with a valid definition, and its draft application by roster to the whole company. */
function waSurveysApplication(Tenant $tenant, SurveyMode $mode = SurveyMode::Anonymous): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => ownerOf($tenant)->id, 'mode' => $mode, 'name' => 'Encuesta secreta de capacitación']);
    $version = SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);

    return Application::factory()->roster()->create([
        'tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id, 'name' => 'Grupo del turno nocturno',
        'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08', 'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
    ]);
}

/**
 * `$count` people of `$tenant`, each with their own email and phone.
 *
 * @return Illuminate\Support\Collection<int, Employee>
 */
function waSurveysPeople(Tenant $tenant, int $count): Illuminate\Support\Collection
{
    $plant = WorkCenter::factory()->for($tenant)->create();
    $area = Area::factory()->create(['tenant_id' => $tenant->id]);

    return Employee::factory()->count($count)->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id])->values()
        ->each(fn (Employee $employee, int $i) => $employee->update(['mobile' => '+52818687'.str_pad((string) (5700 + $i), 4, '0', STR_PAD_LEFT), 'email' => "persona{$i}@example.test"]));
}

/** Launches `$application` and runs every job of its batch. */
function waSurveysLaunch(Application $application): Application
{
    Bus::fake();
    $launched = resolve(LaunchApplication::class)->handle($application);
    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs): bool {
        $jobs = $batch->jobs->all();

        return true;
    });
    foreach ($jobs as $job) {
        expect($job)->toBeInstanceOf(SendInvitations::class);
        $job->handle();
    }

    return $launched;
}

it('names, in every message, its invitation by the mode of the survey and the application it is for', function (SurveyMode $mode, string $type): void {
    $tenant = surveysCompany();
    workIn($tenant);
    waSurveysPeople($tenant, 5);
    $application = waSurveysLaunch(waSurveysApplication($tenant, $mode));
    $ids = Invitation::query()->pluck('id')->all();

    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 5);
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail) use ($ids, $application, $type): bool {
        $reference = $mail->deliveryReference();

        return $reference !== null && $reference->type === $type && in_array($reference->id, $ids, true)
            && $reference->sourceType === InvitationReference::SURVEY_APPLICATION && $reference->sourceId === $application->id;
    });
})->with([
    [SurveyMode::Anonymous, 'survey_invitation_anonymous'],
    [SurveyMode::Identified, 'survey_invitation_identified'],
]);

/** What this module tells Messaging for an invitation of the given type, as the WhatsApp job asks it. */
function waSurveysLinks(string $type): InvitationLinks
{
    app()->forgetScopedInstances();

    return collect(app()->tagged(InvitationLinks::TAG))->sole(fn (InvitationLinks $links): bool => $links->type() === $type);
}

describe('what Messaging is told when it sends', function (): void {
    beforeEach(function (): void {
        $this->tenant = surveysCompany();
        $this->tenant->update(['trade_name' => 'Autopartes del Bajío']);
        workIn($this->tenant->refresh());
        waSurveysPeople($this->tenant, 5);
    });

    it('gives the phone, the template of its mode, the company and the last day, and the personal link: never the survey, the application nor a field', function (SurveyMode $mode, string $type, string $template): void {
        waSurveysLaunch(waSurveysApplication($this->tenant, $mode));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();

        $answer = waSurveysLinks($type)->whatsApp($invitation->id);

        expect($answer?->mobile)->toBe(Employee::query()->findOrFail($invitation->employee_id)->mobile)
            ->and($answer->template)->toBe($template)
            ->and($answer->template)->toBe((new TemplateRegistry)->forInvitation($type)->key)
            ->and($answer->bodyParameters)->toBe(['Autopartes del Bajío', '8 de marzo'])
            ->and($answer->buttonSuffix)->toBe($invitation->surveyToken())
            ->and(json_encode($answer, JSON_THROW_ON_ERROR))->not->toContain('secreta')->not->toContain('nocturno')->not->toContain('almac');
    })->with([
        [SurveyMode::Anonymous, 'survey_invitation_anonymous', 'custom_survey_invite_anonymous_v1'],
        [SurveyMode::Identified, 'survey_invitation_identified', 'custom_survey_invite_identified_v1'],
    ]);

    it('tells nothing once the invitation no longer waits, or for an invitation of the other mode', function (): void {
        $application = waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();
        $links = fn (): InvitationLinks => waSurveysLinks('survey_invitation_anonymous');
        expect($links()->whatsApp($invitation->id))->not->toBeNull()
            ->and(waSurveysLinks('survey_invitation_identified')->whatsApp($invitation->id))->toBeNull()
            ->and($links()->whatsApp((string) Illuminate\Support\Str::uuid()))->toBeNull();

        $invitation->update(['answered' => true]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $invitation->update(['answered' => false, 'cancelled' => true]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $invitation->update(['cancelled' => false]);
        $application->update(['status' => ApplicationStatus::Closed]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $application->update(['status' => ApplicationStatus::Open]);
        expect($links()->whatsApp($invitation->id))->not->toBeNull();
        // 06:00 UTC of the 9th is 00:00 in Mexico, the first second after its last day.
        $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));
        expect($links()->whatsApp($invitation->id))->not->toBeNull();
        $this->travelTo(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC'));
        expect($links()->whatsApp($invitation->id))->toBeNull();
    });

    it('tells nothing for a person who lost their mobile or left the roster', function (): void {
        waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();
        $person = Employee::query()->findOrFail($invitation->employee_id);
        $mobile = $person->mobile;

        $person->update(['mobile' => null]);
        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
        $person->update(['mobile' => $mobile, 'deactivated_at' => now()]);
        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
    });

    it('tells nothing while the company is blocked or without the module', function (Closure $stop): void {
        waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();

        $stop($this->tenant);
        workIn($this->tenant->refresh());

        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
    })->with([
        'suspended' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    ]);
});

/**
 * A company with a plan (100 WhatsApp messages a month), the module, WhatsApp first and mail second, as Engagement's tests
 * set it up: the real ChannelPicker, consent and quota decide. A plan takes its quotas when it starts: `$quotas` come first.
 *
 * @param  array<string, int>  $quotas
 */
function waSurveysWhatsAppCompany(array $quotas = []): Tenant
{
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100, ...$quotas]);
    [, $account] = paidCompany();
    $tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Autopartes del Bajío']));
    resolve(App\Modules\Tenancy\Actions\GrantModule::class)->handle($tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());
    TenantChannelFactory::new()->for($tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($tenant)->create(['channel' => 'mail', 'preference' => 2]);
    workIn($tenant->refresh());

    return $tenant;
}

/** @return list<string> the channels of each message sent */
function waSurveysChannelsSent(): array
{
    $sent = [];
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels) use (&$sent): bool {
        $sent[] = implode(',', $channels);

        return true;
    });

    return $sent;
}

function waSurveysReserved(string $meter): int
{
    return (int) UsageCounter::query()->where('meter', $meter)->sum('reserved');
}

describe('sending by WhatsApp', function (): void {
    beforeEach(function (): void {
        $this->tenant = waSurveysWhatsAppCompany();
    });

    it('writes to each person through one channel only, holds each channel, and keeps it in invited_via', function (): void {
        $staff = waSurveysPeople($this->tenant, 7);
        $staff[4]->update(['mobile' => null]);
        $staff[5]->update(['mobile' => null, 'email' => null]);
        Log::spy();

        $application = waSurveysLaunch(waSurveysApplication($this->tenant));

        $invitations = Invitation::query()->get()->keyBy('employee_id');
        expect($invitations[$staff[0]->id]->invited_via)->toBe('whatsapp')
            ->and($invitations[$staff[0]->id]->invitation_status)->toBe(InvitationStatus::Sent)
            ->and($invitations[$staff[0]->id]->token_hash)->toBe(Invitation::hashToken($invitations[$staff[0]->id]->surveyToken()))
            ->and($invitations[$staff[4]->id]->invited_via)->toBe('mail')
            ->and($invitations[$staff[5]->id]->invited_via)->toBeNull()
            ->and($invitations[$staff[5]->id]->invitation_status)->toBe(InvitationStatus::Unreachable)
            ->and(waSurveysReserved('whatsapp'))->toBe(5)
            ->and(waSurveysReserved('email_campaign'))->toBe(1);
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 6);
        expect(array_count_values(waSurveysChannelsSent()))->toEqual(['whatsapp' => 5, 'mail' => 1]);
        Log::shouldHaveReceived('info')->with('surveys.invitations_queued', ['application_id' => $application->id, 'queued' => 6, 'unreachable' => 1, 'by_whatsapp' => 5])->once();
        Log::shouldHaveReceived('info')->with('surveys.invitations_sent', ['application_id' => $application->id, 'sent' => 6, 'skipped_reminders' => 0])->once();
    });

    it('caps only the mail per minute: every WhatsApp message goes out and only the second mail sends the job back to wait', function (): void {
        config(['campaigns.invitations_per_minute' => 1]);
        $staff = waSurveysPeople($this->tenant, 5);
        Bus::fake();
        resolve(LaunchApplication::class)->handle(waSurveysApplication($this->tenant));
        $job = waSurveysBatch()[0];
        // The job goes through its people in a stable order: the last two are left with mail only.
        $last = Invitation::query()->orderBy('id')->get()->slice(3)->pluck('employee_id')->all();
        Employee::query()->whereKey($last)->update(['mobile' => null]);
        $job->withFakeQueueInteractions();

        $job->handle();

        $job->assertReleased();
        expect(array_count_values(waSurveysChannelsSent()))->toEqual(['whatsapp' => 3, 'mail' => 1])
            ->and(RateLimiter::attempts('survey-invitations'))->toBe(2)
            ->and(Invitation::query()->whereIn('employee_id', $last)->where('invitation_status', InvitationStatus::Queued)->count())->toBe(1);
    });

    it('writes, on a first send, the channel it goes out by now, though an earlier attempt wrote another', function (): void {
        waSurveysPeople($this->tenant, 5);
        Bus::fake();
        resolve(LaunchApplication::class)->handle(waSurveysApplication($this->tenant));
        $job = waSurveysBatch()[0];
        // An attempt that died after writing the channel: the person is WhatsApp-first now, and was never invited.
        $stale = Invitation::query()->orderBy('id')->firstOrFail();
        $stale->update(['invited_via' => 'mail']);

        $job->handle();

        expect($stale->refresh()->invited_via)->toBe('whatsapp')
            ->and($stale->invited_at)->not->toBeNull();
    });

    it('holds all the WhatsApp messages of a launch or none: what does not fit launches nothing', function (): void {
        $this->tenant = waSurveysWhatsAppCompany(['billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 4]);
        waSurveysPeople($this->tenant, 5);
        $application = waSurveysApplication($this->tenant);

        expect(fn () => resolve(LaunchApplication::class)->handle($application))->toThrow(WhatsAppQuotaExceeded::class);

        expect(Invitation::query()->count())->toBe(0)
            ->and($application->refresh()->status)->toBe(ApplicationStatus::Draft)
            ->and(waSurveysReserved('whatsapp'))->toBe(0)
            ->and(waSurveysReserved('email_campaign'))->toBe(0);
    });

    it('opens on its day though one channel does not fit: who that channel reaches is failed, the other channel still goes out', function (string $short): void {
        $prefix = 'billing.versions.v2.plans.cumplimiento.quotas.';
        $this->tenant = waSurveysWhatsAppCompany($short === 'whatsapp' ? ["{$prefix}whatsapp" => 3] : ["{$prefix}email_minimum" => 1, "{$prefix}email_per_seat" => 0]);
        $staff = waSurveysPeople($this->tenant, 6);
        $staff[4]->update(['mobile' => null]);
        $staff[5]->update(['mobile' => null]);
        Bus::fake();
        $application = waSurveysApplication($this->tenant);
        $application->update(['opens_on' => '2027-03-02']);
        resolve(LaunchApplication::class)->handle($application);
        Log::spy();

        $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
        $this->artisan('surveys:open-due')->assertSuccessful();

        $failed = $short === 'whatsapp' ? [0, 1, 2, 3] : [4, 5];
        $statuses = Invitation::query()->get()->keyBy('employee_id')->map(fn (Invitation $invitation): ?InvitationStatus => $invitation->invitation_status);
        foreach ($staff as $i => $person) {
            expect($statuses[$person->id])->toBe(in_array($i, $failed, true) ? InvitationStatus::Failed : InvitationStatus::Queued);
        }
        expect($application->refresh()->status)->toBe(ApplicationStatus::Open);
        Log::shouldHaveReceived('warning')->with('surveys.invitations_failed', ['application_id' => $application->id, 'failed' => count($failed), 'reason' => "{$short}_quota"])->once();
    })->with(['whatsapp', 'mail']);

    it('keeps everything on mail while the function is off, whatever the company rows say', function (): void {
        config(['whatsapp.enabled' => false]);
        waSurveysPeople($this->tenant, 5);

        waSurveysLaunch(waSurveysApplication($this->tenant));

        expect(Invitation::query()->pluck('invited_via')->unique()->all())->toBe(['mail'])
            ->and(waSurveysReserved('whatsapp'))->toBe(0)
            ->and(array_values(array_unique(waSurveysChannelsSent())))->toBe(['mail']);
    });

    it('reminds through WhatsApp whoever the invitation reached there, with the same link, and invited_via stays as it went out', function (): void {
        // Spec 2026-11-30, «Encuestas personalizadas»: before, a reminder never went by WhatsApp and a person with only WhatsApp got none.
        $staff = waSurveysPeople($this->tenant, 6);
        $staff[5]->update(['email' => null]);
        $application = waSurveysLaunch(waSurveysApplication($this->tenant));
        $hash = Invitation::query()->where('employee_id', $staff[5]->id)->value('token_hash');
        Notification::fake();
        Bus::fake();

        resolve(RemindPending::class)->handle($application);
        foreach (waSurveysBatch() as $job) {
            $job->handle();
        }

        $invitations = Invitation::query()->get()->keyBy('employee_id');
        Notification::assertSentOnDemandTimes(SurveyInvitation::class, 6);
        expect(array_values(array_unique(waSurveysChannelsSent())))->toBe(['whatsapp'])
            ->and($invitations[$staff[0]->id]->invited_via)->toBe('whatsapp')
            ->and($invitations[$staff[5]->id]->token_hash)->toBe($hash)
            ->and($invitations[$staff[5]->id]->invitation_status)->toBe(InvitationStatus::Sent)
            ->and(waSurveysReserved('whatsapp'))->toBe(12);
    });

    it('sends by WhatsApp, on a reminder, to whoever was never invited and is reached first by WhatsApp: never unreachable', function (): void {
        $staff = waSurveysPeople($this->tenant, 6);
        $late = $staff[5];
        $late->update(['email' => null, 'mobile' => null]);
        $application = waSurveysLaunch(waSurveysApplication($this->tenant));
        expect(Invitation::query()->where('employee_id', $late->id)->value('invitation_status'))->toBe(InvitationStatus::Unreachable);
        // RH adds the phone afterwards: the reminder is the first message this person gets.
        $late->update(['mobile' => '+528186879999']);
        Notification::fake();
        Bus::fake();
        Log::spy();

        resolve(RemindPending::class)->handle($application);
        $jobs = waSurveysBatch();
        $waiting = Invitation::query()->where('employee_id', $late->id)->sole();
        expect($waiting->invitation_status)->toBe(InvitationStatus::Queued);
        foreach ($jobs as $job) {
            $job->handle();
        }

        $invited = $waiting->refresh();
        expect($invited->invitation_status)->toBe(InvitationStatus::Sent)
            ->and($invited->invited_via)->toBe('whatsapp')
            ->and($invited->invited_at)->not->toBeNull();
        Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $message, array $channels, Illuminate\Notifications\AnonymousNotifiable $notifiable): bool => $channels === ['whatsapp'] && $notifiable->routes === ['whatsapp' => '+528186879999']
            // Their first message: the invitation's template, not the reminder's.
            && $message->deliveryReference()?->template === null);
        // The other five were invited by WhatsApp and are reminded there too (spec 2026-11-30, «Encuestas personalizadas»).
        Log::shouldHaveReceived('info')->with('surveys.invitations_queued', ['application_id' => $application->id, 'queued' => 6, 'unreachable' => 0, 'by_whatsapp' => 6])->once();
    });
});

/**
 * The jobs of the one batch that was queued.
 *
 * @return list<SendInvitations>
 */
function waSurveysBatch(): array
{
    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs): bool {
        $jobs = $batch->jobs->all();

        return true;
    });

    return $jobs;
}

it('keeps the answers of both modes with no column nor key towards Messaging: the channel lives only in the invitation', function (string $table): void {
    $suspicious = array_values(array_filter(Illuminate\Support\Facades\Schema::getColumnListing($table), fn (string $column): bool => preg_match('/channel|invited_via|wamid|provider_message|token|phone|mobile|recipient|delivery|invitation/', $column) === 1));
    $keys = DB::select(<<<'SQL'
        select ccu.table_name as target
        from information_schema.table_constraints tc
        join information_schema.constraint_column_usage ccu on ccu.constraint_name = tc.constraint_name and ccu.constraint_schema = tc.constraint_schema
        where tc.constraint_type = 'FOREIGN KEY' and tc.table_name = ?
    SQL, [$table]);

    expect(Illuminate\Support\Facades\Schema::hasTable($table))->toBeTrue()
        ->and($suspicious)->toBe([])
        ->and(array_values(array_filter($keys, fn (object $key): bool => str_starts_with($key->target, 'messaging_') || $key->target === 'survey_invitations')))->toBe([]);
})->with(['survey_responses', 'survey_comments', 'survey_identified_responses']);
