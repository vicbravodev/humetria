<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\MailQuota;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Events\WhatsAppMessageFailed;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Listeners\FallBackToMail;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantChannel;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;

mutates(FallBackToMail::class);

/*
 * When WhatsApp fails for good, the person gets their link by mail instead: a new link (the one that went by WhatsApp stops
 * working), mail held from the quota first, and only while the invitation still waits.
 */

beforeEach(function (): void {
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Autopartes del Bajío']));
    resolve(App\Modules\Tenancy\Actions\GrantModule::class)->handle($this->tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'mail', 'preference' => 2]);
    workIn($this->tenant->refresh());

    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->count(5)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id])->values()
        ->each(fn (Employee $employee, int $i) => $employee->update(['mobile' => '+52818687'.str_pad((string) (5700 + $i), 4, '0', STR_PAD_LEFT), 'email' => "persona{$i}@example.test"]));
    $survey = Survey::factory()->create(['tenant_id' => $this->tenant->id, 'owner_user_id' => ownerOf($this->tenant)->id, 'mode' => SurveyMode::Anonymous]);
    $version = SurveyVersion::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);
    // The queue is sync: the batch of invitations runs as the launch commits.
    $this->application = resolve(LaunchApplication::class)->handle(Application::factory()->roster()->create([
        'tenant_id' => $this->tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id,
        'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08', 'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
    ]));
    // WhatsApp is the channel of everyone.
    Notification::fake();
    $this->invitation = Invitation::query()->orderBy('id')->firstOrFail();
    $this->employee = Employee::query()->findOrFail($this->invitation->employee_id);
    $this->oldToken = $this->invitation->surveyToken();
});

function customSurveyWaFailure(Invitation $invitation, Application $application, FailureCause $cause = FailureCause::NoWhatsappAccount, string $type = InvitationReference::SURVEY_INVITATION_ANONYMOUS): WhatsAppMessageFailed
{
    return new WhatsAppMessageFailed(
        (string) Str::uuid(),
        $invitation->tenant_id,
        CarbonImmutable::now(),
        new InvitationReference($type, $invitation->id, InvitationReference::SURVEY_APPLICATION, $application->id),
        $cause,
    );
}

function customSurveyMailReserved(Tenant $tenant): int
{
    return (int) UsageCounter::query()->where('tenant_id', $tenant->id)->where('meter', 'email_campaign')->sum('reserved');
}

it('leaves the link alone when a reminder or the news of a later last day fails on WhatsApp: the person still holds the invitation that reached them', function (string $template): void {
    Log::spy();
    $failure = customSurveyWaFailure($this->invitation, $this->application);

    event(new WhatsAppMessageFailed($failure->deliveryId, $failure->tenantId, $failure->createdAt, new InvitationReference(InvitationReference::SURVEY_INVITATION_ANONYMOUS, $this->invitation->id, InvitationReference::SURVEY_APPLICATION, $this->application->id, $template), $failure->cause));

    expect($this->invitation->refresh()->surveyToken())->toBe($this->oldToken)
        ->and($this->invitation->invited_via)->toBe('whatsapp');
    Notification::assertNothingSent();
    Log::shouldHaveReceived('info')->with('surveys.fallback_unneeded', ['invitation_id' => $this->invitation->id])->once();
})->with(['custom_survey_reminder_anonymous_v1', 'custom_survey_reminder_identified_v1', 'custom_survey_extended_v1']);

it('still falls back when the invitation itself fails, its template named as Messaging names it', function (): void {
    $failure = customSurveyWaFailure($this->invitation, $this->application);

    event(new WhatsAppMessageFailed($failure->deliveryId, $failure->tenantId, $failure->createdAt, new InvitationReference(InvitationReference::SURVEY_INVITATION_ANONYMOUS, $this->invitation->id, InvitationReference::SURVEY_APPLICATION, $this->application->id, 'custom_survey_invite_anonymous_v1'), $failure->cause));

    expect($this->invitation->refresh()->surveyToken())->not->toBe($this->oldToken);
    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 1);
});

it('rotates the link and mails the person when WhatsApp fails for good, the unapproved template included', function (FailureCause $cause): void {
    expect($this->invitation->invited_via)->toBe('whatsapp');
    $reservedBefore = customSurveyMailReserved($this->tenant);
    Log::spy();

    event(customSurveyWaFailure($this->invitation, $this->application, $cause));

    $invitation = $this->invitation->refresh();
    $newToken = $invitation->surveyToken();
    expect($newToken)->not->toBe($this->oldToken)
        ->and($invitation->invited_via)->toBe('mail')
        ->and($invitation->token_version)->toBe(1)
        ->and($invitation->token_hash)->toBe(Invitation::hashToken($newToken))
        ->and(customSurveyMailReserved($this->tenant))->toBe($reservedBefore + 1);
    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 1);
    Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool => $channels === ['mail']
        && $notifiable->routes === ['mail' => $this->employee->email]
        && str_contains((string) $mail->toMail($notifiable)->actionUrl, $newToken)
        && $mail->deliveryReference()?->id === $invitation->id);
    Log::shouldHaveReceived('info')->with('surveys.fallback_sent', ['invitation_id' => $invitation->id, 'cause' => $cause->value])->once();
})->with([FailureCause::NoWhatsappAccount, FailureCause::TemplateNotApproved]);

it('takes over an identified survey too', function (): void {
    Survey::query()->update(['mode' => SurveyMode::Identified]);

    event(customSurveyWaFailure($this->invitation, $this->application, type: InvitationReference::SURVEY_INVITATION_IDENTIFIED));

    expect($this->invitation->refresh()->invited_via)->toBe('mail')->and($this->invitation->token_version)->toBe(1);
    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 1);
});

it('does not put the phone in the logs, whether it falls back or not', function (Closure $prepare): void {
    $prepare($this->employee);
    $logged = [];
    Illuminate\Support\Facades\Event::listen(Illuminate\Log\Events\MessageLogged::class, function (Illuminate\Log\Events\MessageLogged $log) use (&$logged): void {
        $logged[] = $log->message.' '.json_encode($log->context, JSON_THROW_ON_ERROR);
    });

    event(customSurveyWaFailure($this->invitation, $this->application));
    (new FallBackToMail)->failed(customSurveyWaFailure($this->invitation, $this->application), new RuntimeException('x'));

    // Every line it wrote, its own ones among them, and none carries the phone, in any shape.
    $digits = substr((string) $this->employee->mobile, 3);
    expect(array_filter($logged, fn (string $line): bool => str_starts_with($line, 'surveys.fallback_')))->toHaveCount(2)
        ->and(array_filter($logged, fn (string $line): bool => str_contains($line, $digits) || str_contains($line, (string) $this->employee->mobile)))->toBe([]);
})->with([
    'it falls back' => [fn (Employee $employee) => null],
    'no email' => [fn (Employee $employee) => $employee->update(['email' => null])],
]);

it('does nothing for a cause the mail does not take over from, or for an invitation of another module', function (): void {
    foreach ([FailureCause::Paused, FailureCause::InvitationClosed, FailureCause::SpamLimited] as $cause) {
        event(customSurveyWaFailure($this->invitation, $this->application, $cause));
    }
    event(customSurveyWaFailure($this->invitation, $this->application, type: InvitationReference::ENGAGEMENT_INVITATION));
    (new FallBackToMail)->failed(customSurveyWaFailure($this->invitation, $this->application, type: InvitationReference::ENGAGEMENT_INVITATION), new RuntimeException('x'));
    (new FallBackToMail)->failed(customSurveyWaFailure($this->invitation, $this->application, FailureCause::Paused), new RuntimeException('x'));

    Notification::assertNothingSent();
    expect($this->invitation->refresh()->token_version)->toBe(0)
        ->and($this->invitation->invited_via)->toBe('whatsapp')
        ->and($this->invitation->invitation_status)->toBe(InvitationStatus::Sent);
});

it('does not fall back when the person has no email, the company turned its mail off, or the invitation no longer waits', function (string $case): void {
    Log::spy();
    match ($case) {
        'no email' => $this->employee->update(['email' => null]),
        'deactivated' => $this->employee->update(['deactivated_at' => now()]),
        'mail off' => TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $this->tenant->id)->where('channel', 'mail')->update(['enabled' => false]),
        'answered' => $this->invitation->update(['answered' => true]),
        'cancelled' => $this->invitation->update(['cancelled' => true]),
        'closed' => $this->application->update(['status' => ApplicationStatus::Closed]),
        'past its last day' => $this->travelTo(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC')),
        'blocked' => $this->tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()]),
        'without the module' => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($this->tenant, 'custom_surveys', 'Fin del piloto', superadmin()),
    };
    // Revoking the module tells the owner; only the invitation matters here.
    Notification::fake();
    app()->forgetScopedInstances();

    event(customSurveyWaFailure($this->invitation, $this->application));

    Notification::assertNothingSent();
    expect($this->invitation->refresh()->token_version)->toBe(0)->and($this->invitation->invited_via)->toBe('whatsapp');
    Log::shouldHaveReceived('info')->with('surveys.fallback_unavailable', ['invitation_id' => $this->invitation->id, 'cause' => 'no_whatsapp_account'])->once();
})->with(['no email', 'deactivated', 'mail off', 'answered', 'cancelled', 'closed', 'past its last day', 'blocked', 'without the module']);

it('still falls back in the last second of the last day in Mexico', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));

    event(customSurveyWaFailure($this->invitation, $this->application));

    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 1);
});

it('changes nothing when there is no mail quota left', function (): void {
    Log::spy();
    config(['billing.versions.v2.plans.cumplimiento.quotas.email_minimum' => 3, 'billing.versions.v2.plans.cumplimiento.quotas.email_per_seat' => 0]);
    resolve(Companies::class)->enter($this->tenant->id);
    resolve(MailQuota::class)->reserve(3);
    $reserved = customSurveyMailReserved($this->tenant);

    event(customSurveyWaFailure($this->invitation, $this->application));

    Notification::assertNothingSent();
    expect($this->invitation->refresh()->token_version)->toBe(0)
        ->and($this->invitation->invited_via)->toBe('whatsapp')
        ->and($this->invitation->token_hash)->toBe(Invitation::hashToken($this->oldToken))
        ->and(customSurveyMailReserved($this->tenant))->toBe($reserved)
        ->and($reserved)->toBe(3);
    Log::shouldHaveReceived('info')->with('surveys.fallback_without_quota', ['invitation_id' => $this->invitation->id])->once();
});

it('reuses the rotated link and the hold when the queue retries it: one rotation, one hold, the same link in the mail', function (): void {
    $before = customSurveyMailReserved($this->tenant);
    $event = customSurveyWaFailure($this->invitation, $this->application);

    (new FallBackToMail)->handle($event);
    $link = $this->invitation->refresh()->surveyToken();
    (new FallBackToMail)->handle($event);

    expect($this->invitation->refresh()->token_version)->toBe(1)
        ->and($this->invitation->surveyToken())->toBe($link)
        ->and(customSurveyMailReserved($this->tenant))->toBe($before + 1);
    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 2);
    Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool => str_contains((string) $mail->toMail($notifiable)->actionUrl, $link));
});

it('leaves alone a person the mail already reached with the same link (the demo sends both at once)', function (): void {
    Log::spy();
    $this->invitation->update(['invited_via' => 'mail']);
    $reservedBefore = customSurveyMailReserved($this->tenant);

    event(customSurveyWaFailure($this->invitation, $this->application));

    $invitation = $this->invitation->refresh();
    expect($invitation->token_version)->toBe(0)
        ->and($invitation->surveyToken())->toBe($this->oldToken)
        ->and(customSurveyMailReserved($this->tenant))->toBe($reservedBefore);
    Notification::assertNothingSent();
    Log::shouldHaveReceived('info')->with('surveys.fallback_unneeded', ['invitation_id' => $invitation->id])->once();
});

it('leaves the person as failed, for RH to remind, when the mail never goes out and the tries run out', function (): void {
    Log::spy();

    (new FallBackToMail)->failed(customSurveyWaFailure($this->invitation, $this->application), new RuntimeException('smtp down'));

    expect($this->invitation->refresh()->invitation_status)->toBe(InvitationStatus::Failed)
        ->and(Invitation::query()->where('invitation_status', InvitationStatus::Failed)->count())->toBe(1);
    Log::shouldHaveReceived('warning')->with('surveys.fallback_failed', ['invitation_id' => $this->invitation->id, 'exception' => RuntimeException::class])->once();
});

it('is a queued listener with three tries and the design backoff', function (): void {
    $listener = new FallBackToMail;

    expect($listener)->toBeInstanceOf(Illuminate\Contracts\Queue\ShouldQueue::class)
        ->and($listener->tries)->toBe(3)
        ->and($listener->backoff)->toBe([60, 300]);
});
