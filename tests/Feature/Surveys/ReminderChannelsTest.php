<?php

declare(strict_types=1);

use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\ExtendApplication;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\RemindPending;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Illuminate\Bus\PendingBatch;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

mutates(ExtendApplication::class, RemindPending::class, App\Modules\Surveys\Actions\QueueInvitations::class, SendInvitations::class, SurveyInvitation::class, App\Modules\Surveys\Support\InvitationComposer::class);

/*
 * A reminder and the news of a later last day go as the invitation went: by WhatsApp to whoever the invitation reached there,
 * with a template of their own and the very same link (spec 2026-11-30, «Encuestas personalizadas»); by mail to the rest. The
 * news of a later last day reaches only who was invited and has not answered.
 */

beforeEach(function (): void {
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    // 03:00 UTC of the 2nd is still the 1st in Mexico: the application runs from 2027-03-01 to 2027-03-08.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Autopartes del Bajío']));
    resolve(App\Modules\Tenancy\Actions\GrantModule::class)->handle($this->tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'mail', 'preference' => 2]);
    workIn($this->tenant->refresh());
    $this->owner = ownerOf($this->tenant);
});

/**
 * `$count` people of the company, each with their own email and phone.
 *
 * @return Collection<int, Employee>
 */
function reminderChannelsPeople(Tenant $tenant, int $count): Collection
{
    $plant = WorkCenter::factory()->for($tenant)->create();
    $area = Area::factory()->create(['tenant_id' => $tenant->id]);

    return Employee::factory()->count($count)->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id])->values()
        ->each(fn (Employee $employee, int $i) => $employee->update(['mobile' => '+52818687'.str_pad((string) (5800 + $i), 4, '0', STR_PAD_LEFT), 'email' => "persona{$i}@example.test"]));
}

/** Runs every job of the one batch queued, and forgets what was sent before. */
function reminderChannelsRun(): void
{
    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs): bool {
        $jobs = $batch->jobs->all();

        return true;
    });
    foreach ($jobs as $job) {
        expect($job)->toBeInstanceOf(SendInvitations::class);
        $job->handle();
    }
}

/** An application by roster of a survey in `$mode`, to the whole company, launched and every invitation sent. */
function reminderChannelsLaunch(Tenant $tenant, App\Models\User $owner, SurveyMode $mode = SurveyMode::Anonymous): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => $owner->id, 'mode' => $mode]);
    $version = SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);
    Bus::fake();
    $application = resolve(LaunchApplication::class)->handle(Application::factory()->roster()->create([
        'tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id,
        'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08', 'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
    ]));
    reminderChannelsRun();
    Notification::fake();
    Bus::fake();

    return $application;
}

/**
 * Each message sent: its channels, the template its reference names and the invitation it is for.
 *
 * @return list<array{channels: string, template: string|null, invitation: string|null}>
 */
function reminderChannelsSent(): array
{
    $sent = [];
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $message, array $channels) use (&$sent): bool {
        $sent[] = ['channels' => implode(',', $channels), 'template' => $message->deliveryReference()?->template, 'invitation' => $message->deliveryReference()?->id];

        return true;
    });

    return $sent;
}

/** @return array<string, string> each invitation's link, by id */
function reminderChannelsLinks(): array
{
    return Invitation::query()->orderBy('id')->get()->mapWithKeys(fn (Invitation $invitation): array => [$invitation->id => $invitation->surveyToken()])->all();
}

it('reminds by WhatsApp, with the reminder of its mode and the same link, whoever the invitation reached there; by mail the rest', function (SurveyMode $mode, string $template): void {
    $staff = reminderChannelsPeople($this->tenant, 5);
    $phone = $staff[3]->mobile;
    // Invited by mail: no phone then. RH adds it afterwards; the reminder still goes as the invitation went.
    $staff[3]->update(['mobile' => null]);
    $application = reminderChannelsLaunch($this->tenant, $this->owner, $mode);
    $staff[3]->update(['mobile' => $phone]);
    $links = reminderChannelsLinks();
    $byMail = Invitation::query()->where('employee_id', $staff[3]->id)->sole();

    resolve(RemindPending::class)->handle($application);
    reminderChannelsRun();

    $sent = collect(reminderChannelsSent());
    expect($sent)->toHaveCount(5)
        ->and($sent->where('channels', 'whatsapp')->pluck('template')->unique()->all())->toBe([$template])
        ->and($sent->where('channels', 'whatsapp')->count())->toBe(4)
        ->and($sent->firstWhere('invitation', $byMail->id)['channels'] ?? null)->toBe('mail')
        ->and(reminderChannelsLinks())->toBe($links)
        ->and(Invitation::query()->pluck('token_version')->unique()->all())->toBe([0])
        ->and(Invitation::query()->where('invited_via', 'whatsapp')->count())->toBe(4);
    // What Messaging puts in the button of the reminder: the link the invitation carried.
    $first = Invitation::query()->where('invited_via', 'whatsapp')->orderBy('id')->firstOrFail();
    app()->forgetScopedInstances();
    $type = $mode === SurveyMode::Identified ? InvitationReference::SURVEY_INVITATION_IDENTIFIED : InvitationReference::SURVEY_INVITATION_ANONYMOUS;
    $answer = collect(app()->tagged(InvitationLinks::TAG))->sole(fn (InvitationLinks $links): bool => $links->type() === $type)->whatsApp($first->id);
    expect($answer?->buttonSuffix)->toBe($links[$first->id]);
})->with([
    [SurveyMode::Anonymous, 'custom_survey_reminder_anonymous_v1'],
    [SurveyMode::Identified, 'custom_survey_reminder_identified_v1'],
]);

it('reminds by mail whoever the invitation reached by WhatsApp when the reminder template is not on, or the company turned invitations off there', function (Closure $turnOff): void {
    reminderChannelsPeople($this->tenant, 5);
    $application = reminderChannelsLaunch($this->tenant, $this->owner);
    $turnOff($this->tenant);
    app()->forgetScopedInstances();

    resolve(RemindPending::class)->handle($application);
    reminderChannelsRun();

    expect(array_values(array_unique(array_column(reminderChannelsSent(), 'channels'))))->toBe(['mail'])
        ->and(Invitation::query()->pluck('invited_via')->unique()->all())->toBe(['whatsapp']);
})->with([
    'the template is not on' => [fn (Tenant $tenant) => config(['whatsapp.templates.enabled' => array_values(array_diff(config()->array('whatsapp.templates.enabled'), ['custom_survey_reminder_anonymous_v1']))])],
    'invitations off on WhatsApp' => [fn (Tenant $tenant) => TenantNoticeTopicFactory::new()->create(['tenant_id' => $tenant->id, 'topic' => NoticeTopic::SurveyInvitations, 'whatsapp_enabled' => false, 'person_can_mute' => false])],
]);

it('tells of a later last day whoever was invited and has not answered: by WhatsApp with its template whom it reached there, by mail the rest, with the same link', function (): void {
    $staff = reminderChannelsPeople($this->tenant, 7);
    $staff[3]->update(['mobile' => null]);
    // Never got a link: nothing reached them.
    $staff[4]->update(['mobile' => null, 'email' => null]);
    $application = reminderChannelsLaunch($this->tenant, $this->owner);
    Invitation::query()->where('employee_id', $staff[0]->id)->update(['answered' => true]);
    Invitation::query()->where('employee_id', $staff[1]->id)->update(['cancelled' => true]);
    $never = Invitation::query()->where('employee_id', $staff[4]->id)->sole();
    $links = reminderChannelsLinks();

    $this->actingAs($this->owner)
        ->postJson(route('tenant.surveys.applications.extend', [$this->tenant, $application->survey_id, $application]), ['closes_on' => '2027-03-10'])
        ->assertRedirect();
    reminderChannelsRun();

    $byInvitation = collect(reminderChannelsSent())->keyBy('invitation');
    $invitations = Invitation::query()->get()->keyBy('employee_id');
    expect($byInvitation->keys()->sort()->values()->all())->toBe(collect([$staff[2], $staff[3], $staff[5], $staff[6]])->map(fn (Employee $person): string => $invitations[$person->id]->id)->sort()->values()->all())
        ->and($byInvitation[$invitations[$staff[2]->id]->id])->toMatchArray(['channels' => 'whatsapp', 'template' => 'custom_survey_extended_v1'])
        ->and($byInvitation[$invitations[$staff[3]->id]->id]['channels'])->toBe('mail')
        ->and(reminderChannelsLinks())->toBe($links)
        ->and($never->refresh()->invited_at)->toBeNull()
        ->and($never->invitation_status)->toBe(InvitationStatus::Unreachable);
    Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail']
        && $mail->toMail($notifiable)->subject === 'Tiene hasta el miércoles 10 de marzo para contestar la encuesta');
    // Messaging reads the last day when it sends: the new one.
    app()->forgetScopedInstances();
    $answer = collect(app()->tagged(InvitationLinks::TAG))->sole(fn (InvitationLinks $links): bool => $links->type() === InvitationReference::SURVEY_INVITATION_ANONYMOUS)->whatsApp($invitations[$staff[2]->id]->id);
    expect($answer?->bodyParameters)->toBe(['Autopartes del Bajío', '10 de marzo']);
});

it('moves the last day though the news does not fit in the WhatsApp quota: who it would reach there is left failed, the mail still goes', function (): void {
    $staff = reminderChannelsPeople($this->tenant, 5);
    $staff[4]->update(['mobile' => null]);
    $application = reminderChannelsLaunch($this->tenant, $this->owner);
    // The month's quota used up since the launch.
    UsageCounter::query()->where('meter', 'whatsapp')->update(['reserved' => 100]);
    Log::spy();

    resolve(ExtendApplication::class)->handle($application, CarbonImmutable::parse('2027-03-10'));
    reminderChannelsRun();

    expect($application->refresh()->closes_on->toDateString())->toBe('2027-03-10')
        ->and(Invitation::query()->where('invited_via', 'whatsapp')->pluck('invitation_status')->unique()->all())->toBe([InvitationStatus::Failed])
        ->and(array_column(reminderChannelsSent(), 'channels'))->toBe(['mail']);
    Log::shouldHaveReceived('warning')->with('surveys.invitations_failed', ['application_id' => $application->id, 'failed' => 4, 'reason' => 'whatsapp_quota'])->once();
});
