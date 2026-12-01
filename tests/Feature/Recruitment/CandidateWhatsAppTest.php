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

mutates(CandidateWhatsApp::class, CandidateNoticeLinks::class, CareersStatusCode::class, SentCandidateNotice::class, App\Modules\Recruitment\Support\EloquentCandidateStatusCodes::class);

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
