<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\RemindPending;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\InvitationStatus;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Illuminate\Bus\PendingBatch;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

mutates(RemindPending::class);

/*
 * RH sends the link again, by hand, to whoever of an open application by roster has not answered and was not cancelled: the
 * same link, by mail only, at most once a day in Mexico. The survey never reminds by itself.
 */

/**
 * The jobs of the last batch queued.
 *
 * @return list<SendInvitations>
 */
function lastReminderJobs(): array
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
function remindedLinks(): array
{
    $links = [];
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable) use (&$links): bool {
        $links[(string) $notifiable->routes['mail']] = (string) $mail->toMail($notifiable)->actionUrl;

        return true;
    });

    return $links;
}

beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    $this->tenant = surveysCompany();
    $this->owner = ownerOf($this->tenant);
    workIn($this->tenant);
    $plant = WorkCenter::factory()->for($this->tenant)->create();
    $area = Area::factory()->create(['tenant_id' => $this->tenant->id]);
    Employee::factory()->count(8)->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id]);
    $this->survey = Survey::factory()->create(['tenant_id' => $this->tenant->id, 'owner_user_id' => $this->owner->id]);
    $version = SurveyVersion::factory()->create(['tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'definition' => validSurveyDefinition()]);
    Bus::fake();
    $this->application = resolve(LaunchApplication::class)->handle(Application::factory()->roster()->create([
        'tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'version_id' => $version->id,
        'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08', 'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
    ]));
    lastReminderJobs()[0]->handle();
    $this->firstLinks = remindedLinks();
    Notification::fake();
    Bus::fake();
    $this->remind = fn () => $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.remind', [$this->tenant, $this->survey, $this->application]));
});

it('sends the same link again by mail to whoever has not answered and was not cancelled, and logs it', function (): void {
    Invitation::query()->orderBy('id')->limit(2)->update(['answered' => true]);
    Invitation::query()->where('answered', false)->orderBy('id')->limit(1)->update(['cancelled' => true]);
    $firstSent = Invitation::query()->where('answered', false)->firstOrFail()->invited_at?->toIso8601String();
    Log::spy();
    $this->travel(1)->hours();

    ($this->remind)()->assertRedirect();

    Log::shouldHaveReceived('info')->with('surveys.reminded', ['application_id' => $this->application->id, 'pending' => 5, 'queued' => 5])->once();
    lastReminderJobs()[0]->handle();
    $again = remindedLinks();
    expect($again)->toHaveCount(5)
        ->and(array_diff_assoc($again, $this->firstLinks))->toBe([]);
    Notification::assertSentOnDemand(SurveyInvitation::class, fn (SurveyInvitation $mail, array $channels, AnonymousNotifiable $notifiable): bool => $mail->toMail($notifiable)->subject === 'Tiene hasta el lunes 8 de marzo para contestar la encuesta' && $channels === ['mail']);
    $reminded = Invitation::query()->where('answered', false)->where('cancelled', false)->firstOrFail();
    expect($reminded->invited_at?->toIso8601String())->toBe($firstSent)
        ->and($reminded->invited_via)->toBe('mail')
        ->and($reminded->token_version)->toBe(0);
});

it('reminds once a day in Mexico: a second time that day answers 422, and the next day it reminds again', function (): void {
    ($this->remind)()->assertRedirect();

    // 05:59:59 UTC of the 2nd is still the 1st in Mexico.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 05:59:59', 'UTC'));
    ($this->remind)()->assertUnprocessable()->assertJsonValidationErrors(['application' => RemindPending::ALREADY_TODAY]);
    Bus::assertBatchCount(1);

    $this->travelTo(CarbonImmutable::parse('2027-03-02 06:00:00', 'UTC'));
    ($this->remind)()->assertRedirect();
    Bus::assertBatchCount(2);
    expect($this->application->refresh()->reminded_on?->toDateString())->toBe('2027-03-02');
});

it('reminds only an open application by roster', function (Closure $change, string $message): void {
    $change($this->application);

    ($this->remind)()->assertUnprocessable()->assertJsonValidationErrors(['application' => $message]);

    Bus::assertNothingBatched();
    expect($this->application->refresh()->reminded_on)->toBeNull();
})->with([
    'scheduled' => [fn (Application $application) => $application->update(['status' => ApplicationStatus::Scheduled]), RemindPending::NOT_OPEN],
    'closed' => [fn (Application $application) => $application->update(['status' => ApplicationStatus::Closed]), RemindPending::NOT_OPEN],
    'past its last day while still open' => [function (Application $application): void {
        CarbonImmutable::setTestNow(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC'));
    }, RemindPending::NOT_OPEN],
    'by open link' => [fn (Application $application) => $application->update(['entry' => App\Modules\Surveys\Enums\EntryChannel::OpenLink]), RemindPending::NOT_ROSTER],
]);

it('reminds on its last day in Mexico', function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));

    ($this->remind)()->assertRedirect();

    Bus::assertBatchCount(1);
});

it('leaves with their link whoever the company now reaches only by WhatsApp: a reminder never goes there', function (): void {
    $this->app->instance(App\Modules\Messaging\Contracts\ChannelPicker::class, new class implements App\Modules\Messaging\Contracts\ChannelPicker
    {
        public function route(?string $email, ?string $mobile, bool $whatsAppAllowed = true, ?App\Modules\Tenancy\Data\NoticeTopic $topic = null): array
        {
            return $whatsAppAllowed && $mobile !== null ? ['whatsapp' => $mobile] : [];
        }
    });
    $hashes = Invitation::query()->pluck('token_hash', 'id')->all();

    resolve(RemindPending::class)->handle($this->application);

    Bus::assertNothingBatched();
    expect(Invitation::query()->pluck('token_hash', 'id')->all())->toBe($hashes)
        ->and(Invitation::query()->where('invitation_status', InvitationStatus::Sent)->count())->toBe(8);
});

it('sends no reminder to someone who was deactivated', function (): void {
    $gone = Invitation::query()->orderBy('id')->firstOrFail();
    $this->actingAs($this->owner)->post(route('tenant.employees.deactivate', [$this->tenant, $gone->employee_id]), departure())->assertRedirect();

    expect(resolve(RemindPending::class)->handle($this->application))->toBe(7);
    lastReminderJobs()[0]->handle();
    expect(remindedLinks())->not->toHaveKey((string) Employee::query()->findOrFail($gone->employee_id)->email);
});

it('lets only who manages surveys remind, and answers 404 to an application of another survey', function (): void {
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $this->actingAs($viewer)->postJson(route('tenant.surveys.applications.remind', [$this->tenant, $this->survey, $this->application]))->assertForbidden();

    $other = Survey::factory()->create(['tenant_id' => $this->tenant->id, 'owner_user_id' => $this->owner->id]);
    $this->actingAs($this->owner)->postJson(route('tenant.surveys.applications.remind', [$this->tenant, $other, $this->application]))->assertNotFound();

    Bus::assertNothingBatched();
});

it('does not spend the day of a reminder that queued nobody', function (): void {
    Invitation::query()->update(['answered' => true]);

    expect(resolve(RemindPending::class)->handle($this->application))->toBe(0)
        ->and($this->application->refresh()->reminded_on)->toBeNull();

    Invitation::query()->orderBy('id')->limit(1)->update(['answered' => false]);
    expect(resolve(RemindPending::class)->handle($this->application))->toBe(1)
        ->and($this->application->refresh()->reminded_on?->toDateString())->toBe('2027-03-01');
});
