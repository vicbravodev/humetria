<?php

declare(strict_types=1);

use App\Modules\Billing\Contracts\WhatsAppQuota;
use App\Modules\Billing\Models\UsageCounter;
use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Contracts\WhatsAppGateway;
use App\Modules\Messaging\Data\FailureCause;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Enums\DeliveryStatus;
use App\Modules\Messaging\Jobs\SendWhatsAppMessage;
use App\Modules\Messaging\Models\Delivery;
use App\Modules\Messaging\Models\DeliveryEvent;
use App\Modules\Messaging\Support\FakeWhatsAppGateway;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\SetWhatsAppConsent;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\CareersStatusCode;
use App\Modules\Recruitment\Models\SentCandidateNotice;
use App\Modules\Recruitment\Support\CandidateNoticeLinks;
use App\Modules\Recruitment\Support\CandidateWhatsApp;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantChannel;
use Carbon\CarbonImmutable;
use Database\Factories\Tenancy\TenantChannelFactory;
use Database\Factories\Tenancy\TenantNoticeTopicFactory;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;

mutates(CandidateWhatsApp::class, CandidateNoticeLinks::class, CareersStatusCode::class, SentCandidateNotice::class, App\Modules\Recruitment\Support\EloquentCandidateStatusCodes::class,
    App\Modules\Recruitment\Jobs\SendStageChanged::class, App\Modules\Recruitment\Jobs\SendRejection::class, App\Modules\Recruitment\Jobs\SendInterviewInvitation::class, App\Modules\Recruitment\Jobs\SendInterviewCancellation::class, App\Modules\Recruitment\Jobs\SendOfferEmail::class);

/*
 * Reclutamiento writes by WhatsApp only to a candidate who accepted it for their number (C-06), with the template's words and a
 * button to their status page (`/m/{code}`): one code per company, so it says nothing of anyone and opens nothing (H21).
 */

beforeEach(function (): void {
    CarbonImmutable::setTestNow('2026-11-30 15:00:00');
    config(['whatsapp.enabled' => true, 'whatsapp.paused' => false, 'messaging.recipient_keys' => [1 => base64_encode('a-key')],
        'billing.versions.v2.plans.cumplimiento.quotas.whatsapp' => 100, 'whatsapp.templates.enabled' => ['application_update_v1']]);
    [, $account] = paidCompany();
    $this->tenant = planFor($account, tenant: Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']));
    TenantChannelFactory::new()->for($this->tenant)->whatsAppEnabled()->create(['preference' => 1]);
    TenantChannelFactory::new()->for($this->tenant)->create(['channel' => 'mail', 'preference' => 2]);
    workIn($this->tenant);
    app()->forgetScopedInstances();
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Rogelio Cantú', 'mobile' => '+528112345678']);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $this->candidate->id, 'purpose' => ConsentPurpose::WhatsApp]);
    Queue::fake();
});

function sendToCandidate(Candidate $candidate): void
{
    resolve(CandidateWhatsApp::class)->send($candidate, 'application_update_v1', ['Técnico electricista', 'Acme']);
}

function candidateLinks(): InvitationLinks
{
    return collect(app()->tagged(InvitationLinks::TAG))->firstOrFail(fn (InvitationLinks $links): bool => $links->type() === InvitationReference::CANDIDATE_NOTICE);
}

it('queues the WhatsApp of a candidate who accepted it and holds one message of the month', function (): void {
    Log::spy();

    sendToCandidate($this->candidate);

    $delivery = Delivery::query()->sole();
    $notice = SentCandidateNotice::query()->sole();
    expect($delivery->channel)->toBe('whatsapp')
        ->and($delivery->template)->toBe('application_update_v1')
        ->and($delivery->invitation_type)->toBe(InvitationReference::CANDIDATE_NOTICE)
        ->and($delivery->invitation_id)->toBe($notice->id)
        ->and($delivery->source_type)->toBe(InvitationReference::CANDIDATE_NOTICE)
        ->and($notice->candidate_id)->toBe($this->candidate->id)
        ->and($notice->parameters)->toBe(['Técnico electricista', 'Acme'])
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(1);
    Queue::assertPushed(SendWhatsAppMessage::class, fn (SendWhatsAppMessage $job): bool => $job->deliveryId === $delivery->id);
    Log::shouldHaveReceived('info')->with('recruitment.candidate_whatsapp_queued', ['notice_id' => $notice->id, 'template' => 'application_update_v1'])->once();
});

it('sends nothing and says why when the candidate may not be written by WhatsApp', function (Closure $prepare, string $reason): void {
    $prepare($this);
    Log::spy();

    sendToCandidate($this->candidate->refresh());

    expect(Delivery::query()->count())->toBe(0)->and(SentCandidateNotice::query()->count())->toBe(0);
    Log::shouldHaveReceived('info')->with('recruitment.candidate_whatsapp_skipped', ['candidate_id' => $this->candidate->id, 'template' => 'application_update_v1', 'reason' => $reason])->once();
})->with([
    'never accepted' => [fn ($test) => CandidateConsent::query()->delete(), 'no_consent'],
    'only another candidate accepted' => [fn ($test) => CandidateConsent::query()->update(['candidate_id' => Candidate::factory()->create(['tenant_id' => $test->tenant->id])->id]), 'no_consent'],
    'accepted only the process' => [fn ($test) => CandidateConsent::query()->update(['purpose' => ConsentPurpose::Process]), 'no_consent'],
    'took it back' => [fn ($test) => resolve(SetWhatsAppConsent::class)->handle($test->candidate, false), 'no_consent'],
    'blocked' => [fn ($test) => $test->candidate->update(['blocked_at' => now()]), 'no_consent'],
    'no mobile' => [fn ($test) => $test->candidate->update(['mobile' => null]), 'no_consent'],
    'the template is not approved' => [fn () => config(['whatsapp.templates.enabled' => []]), 'template_disabled'],
    'WhatsApp off in the company' => [fn ($test) => TenantChannel::query()->withoutGlobalScopes()->where('tenant_id', $test->tenant->id)->where('channel', 'whatsapp')->update(['enabled' => false]), 'closed'],
    'recruitment off by WhatsApp' => [fn ($test) => TenantNoticeTopicFactory::new()->create(['tenant_id' => $test->tenant->id, 'topic' => NoticeTopic::Recruitment, 'whatsapp_enabled' => false, 'person_can_mute' => false]), 'closed'],
    'at 80 % of the month' => [fn () => resolve(WhatsAppQuota::class)->reserve(80), 'quota'],
]);

it('sends just below 80 % of the month', function (): void {
    resolve(WhatsAppQuota::class)->reserve(79);

    sendToCandidate($this->candidate);

    expect(SentCandidateNotice::query()->count())->toBe(1);
});

it('never logs the mobile nor the name', function (): void {
    Log::spy();
    sendToCandidate($this->candidate);
    CandidateConsent::query()->delete();
    sendToCandidate($this->candidate);

    Log::shouldNotHaveReceived('info', [Mockery::any(), Mockery::on(fn (mixed $context): bool => str_contains((string) json_encode($context), '8112345678') || str_contains((string) json_encode($context), 'Rogelio'))]);
});

it('tells Messaging, when it runs, the phone, the words and the company\'s code, and nothing once the candidate cannot get it', function (): void {
    sendToCandidate($this->candidate);
    $notice = SentCandidateNotice::query()->sole();

    $message = candidateLinks()->whatsApp($notice->id);

    expect($message?->mobile)->toBe('+528112345678')
        ->and($message?->template)->toBe('application_update_v1')
        ->and($message?->bodyParameters)->toBe(['Técnico electricista', 'Acme'])
        ->and($message?->buttonSuffix)->toBe(CareersStatusCode::query()->sole()->code)
        ->and($message?->buttonSuffix)->toMatch('/\A[A-Za-z0-9]{24}\z/')
        ->and(candidateLinks()->whatsApp((string) Str::uuid()))->toBeNull();

    $this->candidate->update(['blocked_at' => now()]);
    expect(candidateLinks()->whatsApp($notice->id))->toBeNull();
    $this->candidate->update(['blocked_at' => null, 'mobile' => null]);
    expect(candidateLinks()->whatsApp($notice->id))->toBeNull();
});

it('goes all the way to the gateway, and the button opens the company\'s status page', function (): void {
    $gateway = new FakeWhatsAppGateway;
    app()->instance(WhatsAppGateway::class, $gateway);
    sendToCandidate($this->candidate);

    app()->call([new SendWhatsAppMessage(Delivery::query()->sole()->id), 'handle']);

    $sent = $gateway->sent()[0];
    expect($sent->template)->toBe('application_update_v1')
        ->and($sent->to)->toBe('+528112345678')
        ->and($sent->bodyParameters)->toBe(['Técnico electricista', 'Acme']);
    workIn(Tenant::factory()->create());
    $this->get(route('worker.notice.short', $sent->buttonSuffix))->assertRedirect(route('careers.status.show', 'acme'));
});

it('closes the WhatsApp still in the queue when the candidate takes their consent back, without charging it', function (): void {
    $gateway = new FakeWhatsAppGateway;
    app()->instance(WhatsAppGateway::class, $gateway);
    sendToCandidate($this->candidate);
    resolve(SetWhatsAppConsent::class)->handle($this->candidate, false);

    app()->call([new SendWhatsAppMessage(Delivery::query()->sole()->id), 'handle']);

    expect($gateway->sent())->toBe([])
        ->and(Delivery::query()->sole()->status)->toBe(DeliveryStatus::Failed)
        ->and(DeliveryEvent::query()->where('status', DeliveryStatus::Failed)->sole()->failure_cause)->toBe(FailureCause::InvitationClosed)
        ->and(UsageCounter::query()->where('tenant_id', $this->tenant->id)->where('meter', 'whatsapp')->value('reserved'))->toBe(0);
});

it('gives one code per company, the same for every candidate', function (): void {
    $other = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'mobile' => '+528187654321']);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $other->id, 'purpose' => ConsentPurpose::WhatsApp]);
    sendToCandidate($this->candidate);
    sendToCandidate($other);

    $codes = SentCandidateNotice::query()->pluck('id')->map(fn (string $id): ?string => candidateLinks()->whatsApp($id)?->buttonSuffix)->unique()->all();

    expect($codes)->toHaveCount(1)->and(CareersStatusCode::query()->count())->toBe(1);
});

it('keeps each company\'s notices and code apart', function (): void {
    $other = Tenant::factory()->create();
    $theirs = SentCandidateNotice::factory()->create(['tenant_id' => $other->id]);
    $theirCode = CareersStatusCode::factory()->create(['tenant_id' => $other->id])->code;
    sendToCandidate($this->candidate);
    $ours = SentCandidateNotice::query()->sole();

    expect(SentCandidateNotice::query()->pluck('id')->all())->toBe([$ours->id])
        ->and(candidateLinks()->whatsApp($theirs->id))->toBeNull()
        ->and(candidateLinks()->whatsApp($ours->id)?->buttonSuffix)->not->toBe($theirCode);
});

it('forgets a notice a month after it was sent: by then its message ended long ago', function (): void {
    sendToCandidate($this->candidate);
    $this->travel(31)->days();
    resolve(CandidateWhatsApp::class)->send($this->candidate, 'application_update_v1', ['Otra', 'Acme']);

    $this->artisan('model:prune', ['--model' => [SentCandidateNotice::class]])->assertSuccessful();

    expect(SentCandidateNotice::query()->pluck('parameters')->all())->toBe([['Otra', 'Acme']]);
});

/*
 * Task 22: each notice the module mails to the candidate also goes by WhatsApp, after the mail, with only the words its
 * template asks for. A rejection says only «hay novedades»; an interviewer never gets a WhatsApp.
 */

function candidateApplication(Candidate $candidate, array $attributes = []): App\Modules\Recruitment\Models\Application
{
    $vacancy = App\Modules\Recruitment\Models\Vacancy::factory()->create(['tenant_id' => $candidate->tenant_id, 'title' => 'Técnico electricista']);

    return App\Modules\Recruitment\Models\Application::factory()->create(['tenant_id' => $candidate->tenant_id, 'candidate_id' => $candidate->id, 'vacancy_id' => $vacancy->id, ...$attributes]);
}

/** @return list<array{string, list<string>}> */
function sentNotices(): array
{
    return SentCandidateNotice::query()->get()->map(fn (SentCandidateNotice $notice): array => [$notice->template, $notice->parameters])->all();
}

it('tells by WhatsApp, after the mail, that the application has news when it moves or is rejected', function (string $job): void {
    config(['whatsapp.templates.enabled' => ['application_update_v1']]);
    $application = candidateApplication($this->candidate, $job === 'rejection' ? ['disposition' => App\Modules\Recruitment\Enums\Disposition::Rejected, 'disposed_at' => now()] : []);

    match ($job) {
        'stage' => app()->call([new App\Modules\Recruitment\Jobs\SendStageChanged($this->tenant->id, $application->id), 'handle']),
        'rejection' => app()->call([new App\Modules\Recruitment\Jobs\SendRejection($this->tenant->id, $application->id, now()->toIso8601String()), 'handle']),
    };

    expect(sentNotices())->toBe([['application_update_v1', ['Técnico electricista', 'Acme']]]);
})->with(['stage', 'rejection']);

it('invites by WhatsApp to an interview, and says when it changed, in the company\'s clock', function (int $sequence, string $template, array $parameters): void {
    config(['whatsapp.templates.enabled' => ['interview_scheduled_v1', 'interview_rescheduled_v1']]);
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => candidateApplication($this->candidate)->id,
        'starts_at' => '2026-12-01 15:05:00', 'ends_at' => '2026-12-01 16:05:00', 'sequence' => $sequence]);

    app()->call([new App\Modules\Recruitment\Jobs\SendInterviewInvitation($this->tenant->id, $interview->id, App\Modules\Recruitment\Jobs\SendInterviewInvitation::CANDIDATE, 0), 'handle']);

    expect(sentNotices())->toBe([[$template, $parameters]]);
})->with([
    'first time' => [0, 'interview_scheduled_v1', ['Acme', 'Técnico electricista', 'martes 1 de diciembre', '9:05']],
    'rescheduled' => [1, 'interview_rescheduled_v1', ['Técnico electricista', 'Acme', 'martes 1 de diciembre', '9:05']],
]);

// `interview_rescheduled_v1` says «cambió la fecha»: a new place or link alone goes by mail, as the new invitation, but not by WhatsApp.
it('writes by WhatsApp of a rescheduled interview only when its time changed', function (string $starts, string $location, array $sent): void {
    config(['whatsapp.templates.enabled' => ['interview_rescheduled_v1']]);
    Illuminate\Support\Facades\Notification::fake();
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => candidateApplication($this->candidate)->id,
        'starts_at' => '2026-12-01 15:05:00', 'ends_at' => '2026-12-01 16:05:00', 'location' => 'Planta', 'meeting_url' => null]);

    resolve(App\Modules\Recruitment\Actions\RescheduleInterview::class)->handle($interview, new App\Modules\Recruitment\Support\InterviewSlot(
        CarbonImmutable::parse($starts), CarbonImmutable::parse('2026-12-01 16:05:00'), $location, null), 1);
    Queue::assertPushed(App\Modules\Recruitment\Jobs\SendInterviewInvitation::class, 1);
    Queue::pushed(App\Modules\Recruitment\Jobs\SendInterviewInvitation::class)->each(fn (App\Modules\Recruitment\Jobs\SendInterviewInvitation $job): mixed => app()->call([$job, 'handle']));

    expect(sentNotices())->toBe($sent);
    Illuminate\Support\Facades\Notification::assertSentOnDemandTimes(App\Modules\Recruitment\Notifications\InterviewScheduled::class, 1);
})->with([
    'a new time' => ['2026-12-01 15:35:00', 'Planta', [['interview_rescheduled_v1', ['Técnico electricista', 'Acme', 'martes 1 de diciembre', '9:35']]]],
    'only a new place' => ['2026-12-01 15:05:00', 'Oficinas', []],
]);

it('tells by WhatsApp, after the mail, that an interview was cancelled and of which day', function (): void {
    config(['whatsapp.templates.enabled' => ['interview_cancelled_v1']]);
    Illuminate\Support\Facades\Notification::fake();
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => candidateApplication($this->candidate)->id,
        'starts_at' => '2026-12-01 15:05:00', 'ends_at' => '2026-12-01 16:05:00', 'sequence' => 1, 'cancelled_at' => now()]);

    app()->call([new App\Modules\Recruitment\Jobs\SendInterviewCancellation($this->tenant->id, $interview->id, App\Modules\Recruitment\Jobs\SendInterviewInvitation::CANDIDATE, 0), 'handle']);

    expect(sentNotices())->toBe([['interview_cancelled_v1', ['Acme', 'Técnico electricista', 'martes 1 de diciembre']]]);
    Illuminate\Support\Facades\Notification::assertSentOnDemandTimes(App\Modules\Recruitment\Notifications\InterviewCancelled::class, 1);
});

it('never writes by WhatsApp to an interviewer', function (): void {
    config(['whatsapp.templates.enabled' => ['interview_scheduled_v1']]);
    $interview = App\Modules\Recruitment\Models\Interview::factory()->create(['tenant_id' => $this->tenant->id, 'application_id' => candidateApplication($this->candidate)->id]);
    $employee = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'entrevista@acme.test', 'mobile' => '+528112345678']);

    app()->call([new App\Modules\Recruitment\Jobs\SendInterviewInvitation($this->tenant->id, $interview->id, "employee:{$employee->id}", 0), 'handle']);

    expect(SentCandidateNotice::query()->count())->toBe(0);
});

it('tells by WhatsApp about an offer and until which day it can be answered, and nothing when it has no end', function (?string $expiresAt, array $sent): void {
    config(['whatsapp.templates.enabled' => ['offer_sent_v1']]);
    $offer = App\Modules\Recruitment\Models\Offer::factory()->sent()->create(['tenant_id' => $this->tenant->id, 'application_id' => candidateApplication($this->candidate)->id, 'expires_at' => $expiresAt]);

    app()->call([new App\Modules\Recruitment\Jobs\SendOfferEmail($this->tenant->id, $offer->id), 'handle']);

    expect(sentNotices())->toBe($sent);
})->with([
    // 05:00 UTC is still Thursday night in Mexico City.
    'with an end' => ['2026-12-04 05:00:00', [['offer_sent_v1', ['Acme', 'Técnico electricista', 'jueves 3 de diciembre']]]],
    'without one' => [null, []],
]);
