<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Billing\Contracts\StorageGuard;
use App\Modules\Billing\Exceptions\StorageQuotaExceeded;
use App\Modules\Recruitment\Actions\AnswerOffer;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RecordOfferAnswer;
use App\Modules\Recruitment\Actions\ReviseOffer;
use App\Modules\Recruitment\Actions\SendOffer;
use App\Modules\Recruitment\Actions\SubmitOfferForApproval;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use App\Modules\Recruitment\Jobs\SendOfferEmail;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateFile;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\OfferSent;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\OfferApproval;
use App\Modules\Tenancy\Actions\GrantMemberPermissions;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use Illuminate\Http\UploadedFile;
use Illuminate\Notifications\AnonymousNotifiable;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie;

mutates(AnswerOffer::class, SendOffer::class, SubmitOfferForApproval::class, ReviseOffer::class, RecordOfferAnswer::class, OfferApproval::class, App\Modules\Recruitment\Actions\ApproveOffer::class, App\Modules\Recruitment\Actions\DraftOffer::class, App\Modules\Recruitment\Actions\WithdrawOffer::class, SendOfferEmail::class, App\Modules\Recruitment\Support\OfferWording::class);

// Versioned offers (design §6.3, §6.6): RH writes one, it waits for approval only when it leaves the vacancy's range or the
// company always asks, sending it brings the application to the offer stage, and the candidate accepts or declines it from
// their personal link, with proof of the exact version. RH may record the answer by hand, with the signed letter.

beforeEach(function (): void {
    // 18:00 in UTC is 12:00 in Mexico City.
    $this->travelTo('2026-11-27 18:00:00');
    Notification::fake();
    Storage::fake(config()->string('filesystems.recruitment_files'));
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = offerVacancy($this->a);
    $this->candidate = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Abril Montemayor', 'email' => 'abril@example.com']);
    $this->application = offerApplication($this->vacancy, $this->candidate);
});

/** An open vacancy of $18,000 to $22,000 a month with the six stages of the «Estándar» pipeline. */
function offerVacancy(Tenant $tenant, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $tenant->id, 'title' => 'Técnico de mantenimiento eléctrico', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH', ...$attributes]);

    foreach ([StageType::Applied, StageType::Screening, StageType::Interview, StageType::Assessment, StageType::Offer, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'name' => "Etapa {$type->value}", 'type' => $type, 'position' => $position]);
    }

    return $vacancy;
}

function offerStage(Vacancy $vacancy, StageType $type): string
{
    return PipelineStage::query()->withoutGlobalScopes()->where('vacancy_id', $vacancy->id)->where('type', $type)->valueOrFail('id');
}

function offerApplication(Vacancy $vacancy, Candidate $candidate, StageType $type = StageType::Interview, array $attributes = []): Application
{
    return Application::factory()->create(['tenant_id' => $vacancy->tenant_id, 'vacancy_id' => $vacancy->id, 'candidate_id' => $candidate->id, 'pipeline_stage_id' => offerStage($vacancy, $type), ...$attributes]);
}

/** The form of «Hacer oferta»: $21,000 a month, inside the range. */
function offerForm(array $overrides = []): array
{
    return [
        'salary' => '21000', 'salary_unit' => 'MONTH', 'start_on' => '2026-12-07', 'contract_type' => 'indefinite',
        'probation_days' => 30, 'management_or_specialist' => false, 'conditions' => 'Vales de despensa', 'expires_on' => '2026-11-30', ...$overrides,
    ];
}

function offerSent(Application $application, array $attributes = []): Offer
{
    return Offer::factory()->sent()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'sent_at' => now()->subDay(), ...$attributes]);
}

function makeOffer(object $test, array $overrides = [], ?Application $application = null): TestResponse
{
    return $test->post(route('tenant.recruitment.offers.store', [$test->a, ($application ?? $test->application)->id]), offerForm($overrides));
}

/** The candidate's cookie, as spending their personal link opens it. */
function offerCookie(Candidate $candidate): string
{
    $url = resolve(CandidateLinks::class)->issue($candidate);
    $response = test()->post((string) parse_url($url, PHP_URL_PATH), [], ['Sec-Fetch-Site' => 'same-origin']);

    return (string) collect($response->headers->getCookies())->sole(fn (Cookie $cookie): bool => $cookie->getName() === 'candidate_access')->getValue();
}

function answerOffer(Offer $offer, string $cookie, string $answer = 'aceptar', array $server = []): TestResponse
{
    return test()->withServerVariables($server)->withUnencryptedCookie('candidate_access', $cookie)
        ->post("/empleos/acme/seguimiento/ofertas/{$offer->id}/{$answer}", [], ['Sec-Fetch-Site' => 'same-origin']);
}

/** @return list<string> */
function offerAudits(): array
{
    return AuditEntry::query()->where('event', 'like', 'recruitment.offer_%')->orderBy('id')->pluck('event')->all();
}

it('an offer inside the range is ready to send without approval', function (): void {
    makeOffer($this)->assertRedirect()->assertSessionHasNoErrors();

    $offer = Offer::query()->sole();

    expect($offer->status)->toBe(OfferStatus::Approved)
        ->and($offer->version)->toBe(1)
        ->and($offer->salary_cents)->toBe(2_100_000)
        ->and($offer->probation_days)->toBe(30)
        // The last day to answer ends at 23:59:59 of Mexico City: 05:59:59 of the next day in UTC.
        ->and($offer->expires_at?->toIso8601String())->toBe('2026-12-01T05:59:59+00:00')
        ->and($offer->approved_by_user_id)->toBeNull();
});

it('out-of-range salary requires approve-offers', function (): void {
    makeOffer($this, ['salary' => '23500'])->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();

    expect($offer->status)->toBe(OfferStatus::PendingApproval)
        ->and(resolve(OfferApproval::class)->reason($offer, $this->vacancy))->toBe("\$23,500.00\u{A0}MXN al mes sale del rango de la vacante (\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN), un 6.8 % arriba del tope.");

    // Not sent while it waits.
    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasErrors(['offer' => 'Esta oferta espera aprobación antes de enviarse.']);

    // Whoever manages vacancies without «Aprobar ofertas» cannot approve it.
    $writer = memberOf($this->a, TenantRole::Viewer);
    resolve(GrantMemberPermissions::class)->handle(TenantMembership::query()->where('tenant_id', $this->a->id)->where('user_id', $writer->id)->sole(), ['manage-vacancies'], $this->owner);
    $this->actingAs($writer)->post(route('tenant.recruitment.offers.approve', [$this->a, $offer->id]))->assertForbidden();
    expect($offer->refresh()->status)->toBe(OfferStatus::PendingApproval);

    $this->actingAs($this->owner)->post(route('tenant.recruitment.offers.approve', [$this->a, $offer->id]))->assertSessionHasNoErrors();

    expect($offer->refresh()->status)->toBe(OfferStatus::Approved)
        ->and($offer->approved_by_user_id)->toBe($this->owner->id);
});

it('asks for approval and says why when the range cannot tell, or the company always asks', function (array $vacancy, bool $always, string $salary, string $reason): void {
    $this->vacancy->update($vacancy);
    RecruitmentSetting::query()->update(['offers_always_need_approval' => $always]);

    makeOffer($this, ['salary' => $salary])->assertSessionHasNoErrors();
    $offer = Offer::query()->sole();

    expect($offer->status)->toBe(OfferStatus::PendingApproval)
        ->and(resolve(OfferApproval::class)->reason($offer, $this->vacancy->refresh()))->toBe($reason);
})->with([
    'another unit' => [['salary_unit' => 'DAY', 'salary_min_cents' => 60_000, 'salary_max_cents' => 80_000], false, '21000', "\$21,000.00\u{A0}MXN al mes está en otra unidad que el rango de la vacante (\$600.00\u{A0}MXN a \$800.00\u{A0}MXN al día)."],
    'no range' => [['salary_min_cents' => null, 'salary_max_cents' => null, 'salary_unit' => null], false, '21000', "La vacante no tiene rango para comparar \$21,000.00\u{A0}MXN al mes."],
    'under the minimum' => [[], false, '17100', "\$17,100.00\u{A0}MXN al mes sale del rango de la vacante (\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN), un 5.0 % abajo del mínimo."],
    'always asked' => [[], true, '21000', 'La empresa pide aprobar toda oferta.'],
]);

it('the ends of the range need no approval', function (string $salary): void {
    makeOffer($this, ['salary' => $salary])->assertSessionHasNoErrors();

    expect(Offer::query()->sole()->status)->toBe(OfferStatus::Approved);
})->with(['18000', '22000']);

it('probation over 30 days without the flag fails', function (int $days, bool $flag, bool $fails): void {
    $response = makeOffer($this, ['probation_days' => $days, 'management_or_specialist' => $flag]);

    if ($fails) {
        $response->assertSessionHasErrors('probation_days');
        expect(Offer::query()->count())->toBe(0);
    } else {
        $response->assertSessionHasNoErrors();
        expect(Offer::query()->sole()->probation_days)->toBe($days);
    }
})->with([
    '30 days' => [30, false, false],
    '31 days' => [31, false, true],
    '180 days of a management post' => [180, true, false],
    '181 days of a management post' => [181, true, true],
]);

it('the action itself refuses a probation the law does not allow', function (): void {
    $sent = offerSent($this->application);

    expect(fn () => resolve(ReviseOffer::class)->handle($sent, new App\Modules\Recruitment\Data\OfferTerms(2_100_000, 'MONTH', now()->toImmutable()->addWeek(), 'indefinite', 31, false, null, now()->toImmutable()->addDays(3)), $this->owner->id))
        ->toThrow(Illuminate\Validation\ValidationException::class);
    expect($sent->refresh()->status)->toBe(OfferStatus::Sent);
});

it('sending brings the application to the offer stage with its own event and emails the candidate', function (): void {
    makeOffer($this);
    $offer = Offer::query()->sole();

    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasNoErrors();

    $transition = StageTransition::query()->where('application_id', $this->application->id)->sole();

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent)
        ->and($offer->sent_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($this->application->refresh()->pipeline_stage_id)->toBe(offerStage($this->vacancy, StageType::Offer))
        ->and($transition->event)->toBe(TransitionEvent::Offer)
        ->and($transition->from_type)->toBe(StageType::Interview)
        ->and($transition->to_type)->toBe(StageType::Offer)
        ->and($transition->actor_key)->toBe("user:{$this->owner->id}");

    Notification::assertSentOnDemand(OfferSent::class, function (OfferSent $mail, array $channels, AnonymousNotifiable $to): bool {
        $rendered = $mail->toMail($to);
        $lines = implode("\n", $rendered->introLines);

        return $to->routes['mail'] === 'abril@example.com'
            && $rendered->subject === 'Oferta para Técnico de mantenimiento eléctrico'
            && str_contains($lines, "Salario: \$21,000.00\u{A0}MXN al mes.")
            && str_contains($lines, 'Contrato: Por tiempo indeterminado, con 30 días de prueba.')
            && str_contains($lines, 'Puede responderla hasta el 30 de noviembre de 2026 a las 23:59.')
            && str_contains((string) $rendered->actionUrl, '/empleos/acme/seguimiento/');
    });
});

it('a new version sent to an application already in the offer stage moves nothing', function (): void {
    $this->application->update(['pipeline_stage_id' => offerStage($this->vacancy, StageType::Offer)]);
    makeOffer($this);

    $this->post(route('tenant.recruitment.offers.send', [$this->a, Offer::query()->sole()->id]))->assertSessionHasNoErrors();

    expect(StageTransition::query()->count())->toBe(0);
});

it('the offer email is not sent once the offer was replaced, or to a candidate without email', function (string $case): void {
    $offer = offerSent($this->application);

    match ($case) {
        'replaced' => $offer->update(['status' => OfferStatus::Superseded]),
        'no email' => $this->candidate->update(['email' => null, 'employee_id' => App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->a->id])->id]),
    };

    SendOfferEmail::dispatchSync($this->a->id, $offer->id);

    Notification::assertNothingSent();
})->with(['replaced', 'no email']);

it('one offer in play at a time, and none for an application out of the process', function (): void {
    makeOffer($this)->assertSessionHasNoErrors();
    makeOffer($this)->assertSessionHasErrors(['offer' => 'Esta postulación ya tiene una oferta: haz una versión nueva de esa.']);

    $rejected = offerApplication($this->vacancy, Candidate::factory()->create(['tenant_id' => $this->a->id]), attributes: ['disposition' => Disposition::Rejected, 'disposed_at' => now()]);
    makeOffer($this, application: $rejected)->assertSessionHasErrors(['offer' => 'Solo se hace una oferta a una postulación que sigue en el proceso.']);

    expect(Offer::query()->count())->toBe(1);
});

it('after a declined offer a new one is the next version', function (): void {
    offerSent($this->application, ['status' => OfferStatus::Declined, 'answered_at' => now(), 'answered_by' => 'candidate']);

    makeOffer($this)->assertSessionHasNoErrors();

    expect(Offer::query()->orderBy('version')->pluck('version')->all())->toBe([1, 2]);
});

it('revising supersedes the previous version', function (): void {
    $first = offerSent($this->application);

    $this->post(route('tenant.recruitment.offers.revise', [$this->a, $first->id]), offerForm(['salary' => '21500']))->assertSessionHasNoErrors();

    $second = Offer::query()->where('version', 2)->sole();

    expect($first->refresh()->status)->toBe(OfferStatus::Superseded)
        ->and($second->status)->toBe(OfferStatus::Approved)
        ->and($second->salary_cents)->toBe(2_150_000);

    // The old one is no longer revised, sent or withdrawn.
    $this->post(route('tenant.recruitment.offers.revise', [$this->a, $first->id]), offerForm())->assertSessionHasErrors('offer');
    $this->post(route('tenant.recruitment.offers.withdraw', [$this->a, $first->id]))->assertSessionHasErrors('offer');
    expect(Offer::query()->count())->toBe(2);
});

it('an old version cannot be accepted', function (): void {
    $first = offerSent($this->application);
    $cookie = offerCookie($this->candidate);
    $this->post(route('tenant.recruitment.offers.revise', [$this->a, $first->id]), offerForm(['salary' => '21500']));

    answerOffer($first, $cookie)->assertRedirect('/empleos/acme/seguimiento');

    expect($first->refresh()->status)->toBe(OfferStatus::Superseded)
        ->and($first->answered_at)->toBeNull()
        ->and(Offer::acceptedFor($this->application->id))->toBeNull()
        ->and(resolve(AnswerOffer::class)->handle($first, true, '198.51.100.7', 'Navegador'))->toBeFalse();
});

it('an expired offer cannot be accepted', function (): void {
    $offer = offerSent($this->application, ['expires_at' => now()->subMinute()]);
    $cookie = offerCookie($this->candidate);

    answerOffer($offer, $cookie)->assertRedirect();

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent);
    $this->withUnencryptedCookie('candidate_access', $cookie)->get('/empleos/acme/seguimiento')
        ->assertInertia(fn (Assert $page) => $page->where('applications.0.offer.state', 'expired')->where('applications.0.offer.acceptUrl', null)->where('applications.0.offer.declineUrl', null));
});

it('accepting records version, UTC time, IP and user agent', function (): void {
    $offer = offerSent($this->application, ['expires_at' => now()->addMinute()]);
    $cookie = offerCookie($this->candidate);

    $this->withUnencryptedCookie('candidate_access', $cookie)->get('/empleos/acme/seguimiento')
        ->assertInertia(fn (Assert $page) => $page->where('applications.0.offer.state', 'open')
            ->where('applications.0.offer.acceptUrl', route('careers.status.offers.accept', ['acme', $offer->id]))
            ->where('applications.0.offer.terms.0', ['label' => 'Salario', 'value' => "\$14,000.00\u{A0}MXN al mes"])
            ->where('applications.0.offer.terms.2', ['label' => 'Contrato', 'value' => 'Por tiempo indeterminado']));

    answerOffer($offer, $cookie, server: ['REMOTE_ADDR' => '198.51.100.7', 'HTTP_USER_AGENT' => 'Mozilla/5.0 (iPhone)'])->assertRedirect('/empleos/acme/seguimiento');

    $offer->refresh();
    $audit = AuditEntry::query()->where('event', 'recruitment.offer_accepted')->sole();

    expect($offer->status)->toBe(OfferStatus::Accepted)
        ->and($offer->version)->toBe(1)
        ->and($offer->answered_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($offer->accepted_ip)->toBe('198.51.100.7')
        ->and($offer->accepted_user_agent)->toBe('Mozilla/5.0 (iPhone)')
        ->and($offer->answered_by)->toBe('candidate')
        ->and(Offer::acceptedFor($this->application->id)?->id)->toBe($offer->id)
        ->and($audit->subject_id)->toBe($offer->id)
        ->and($audit->tenant_id)->toBe($this->a->id)
        ->and($audit->metadata)->toEqual(['application_id' => $this->application->id, 'version' => 1]);

    // A second tap, either button, answers nothing.
    answerOffer($offer, $cookie, 'declinar')->assertRedirect();
    expect($offer->refresh()->status)->toBe(OfferStatus::Accepted);

    $this->withUnencryptedCookie('candidate_access', $cookie)->get('/empleos/acme/seguimiento')
        ->assertInertia(fn (Assert $page) => $page->where('applications.0.offer.state', 'accepted')->where('applications.0.offer.answeredOn', '27 de noviembre de 2026'));
});

it('answering, revising and recording read the application under its lock, after the offer', function (string $step): void {
    $offer = offerSent($this->application);
    $locks = [];
    Illuminate\Support\Facades\DB::listen(function (Illuminate\Database\Events\QueryExecuted $query) use (&$locks): void {
        if (str_ends_with($query->sql, 'for update')) {
            $locks[] = str_contains($query->sql, 'from "offers"') ? 'offers' : (str_contains($query->sql, 'from "applications"') ? 'applications' : 'other');
        }
    });

    match ($step) {
        'answer' => resolve(AnswerOffer::class)->handle($offer, true, '198.51.100.7', 'Navegador'),
        'revise' => resolve(ReviseOffer::class)->handle($offer, new App\Modules\Recruitment\Data\OfferTerms(2_100_000, 'MONTH', now()->toImmutable()->addWeek(), 'indefinite', 0, false, null, now()->toImmutable()->addDays(3)), $this->owner->id),
        'record' => resolve(RecordOfferAnswer::class)->handle($offer, new App\Modules\Recruitment\Data\OfferAnswerData(true, now()->toImmutable(), null), $this->owner->id),
    };

    expect($locks)->toBe(['offers', 'applications']);
})->with(['answer', 'revise', 'record']);

it('a long browser name is kept cut, not refused', function (): void {
    $offer = offerSent($this->application);

    expect(resolve(AnswerOffer::class)->handle($offer, true, '2001:db8::1', str_repeat('a', 900)))->toBeTrue()
        ->and(mb_strlen((string) $offer->refresh()->accepted_user_agent))->toBe(500);
});

// The metrics measure up to the offer accepted (ISO/TS 30430) and count the answered offers, and the offer goes with its
// candidate when the retention deletes them: the history keeps each answer as its own event, on the day it was answered.
it('each answer goes into the history as its own event, at the moment it was answered', function (string $how): void {
    $this->application->update(['pipeline_stage_id' => offerStage($this->vacancy, StageType::Offer)]);
    $offer = offerSent($this->application, ['sent_at' => now()->subDays(2)]);
    $other = Candidate::factory()->create(['tenant_id' => $this->a->id]);
    $declinedApplication = offerApplication($this->vacancy, $other, StageType::Offer);
    $declined = offerSent($declinedApplication);

    if ($how === 'candidate') {
        answerOffer($offer, offerCookie($this->candidate))->assertRedirect();
        answerOffer($declined, offerCookie($other), 'declinar')->assertRedirect();
    } else {
        $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), ['accept' => '1', 'answered_on' => '2026-11-26'])->assertSessionHasNoErrors();
        $this->post(route('tenant.recruitment.offers.answer', [$this->a, $declined->id]), ['accept' => '0', 'answered_on' => '2026-11-27'])->assertSessionHasNoErrors();
    }

    $accepted = StageTransition::query()->where('application_id', $this->application->id)->sole();
    $refused = StageTransition::query()->where('application_id', $declinedApplication->id)->sole();

    expect($accepted->event)->toBe(TransitionEvent::Accepted)
        ->and($accepted->vacancy_id)->toBe($this->vacancy->id)
        ->and($accepted->source_id)->toBe($this->application->source_id)
        ->and($accepted->from_type)->toBe(StageType::Offer)
        ->and($accepted->to_type)->toBe(StageType::Offer)
        ->and($accepted->to_stage_id)->toBe(offerStage($this->vacancy, StageType::Offer))
        ->and($accepted->occurred_at->toIso8601String())->toBe($offer->refresh()->answered_at?->toIso8601String())
        ->and($accepted->actor_key)->toBe($how === 'candidate' ? 'candidate' : "user:{$this->owner->id}")
        ->and($refused->event)->toBe(TransitionEvent::Declined)
        ->and($refused->from_type)->toBe(StageType::Offer)
        ->and($refused->to_type)->toBe(StageType::Offer)
        ->and($refused->occurred_at->toIso8601String())->toBe($declined->refresh()->answered_at?->toIso8601String())
        ->and($refused->actor_key)->toBe($how === 'candidate' ? 'candidate' : "user:{$this->owner->id}");
})->with(['by the candidate' => 'candidate', 'recorded by HR' => 'hr']);

it('declining needs no reason', function (): void {
    $offer = offerSent($this->application);

    answerOffer($offer, offerCookie($this->candidate), 'declinar')->assertRedirect('/empleos/acme/seguimiento');

    expect($offer->refresh()->status)->toBe(OfferStatus::Declined)
        ->and(AuditEntry::query()->where('event', 'recruitment.offer_declined')->count())->toBe(1);
});

it('an offer of an application no longer in the process cannot be accepted', function (): void {
    $offer = offerSent($this->application);
    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    expect(resolve(AnswerOffer::class)->handle($offer, true, '198.51.100.7', 'Navegador'))->toBeFalse()
        ->and($offer->refresh()->status)->toBe(OfferStatus::Sent);
});

it('a candidate answers only their own offers, and only with their cookie', function (): void {
    $other = offerApplication($this->vacancy, Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'otra@example.com']));
    $offer = offerSent($other);

    answerOffer($offer, offerCookie($this->candidate))->assertNotFound();
    answerOffer($offer, '')->assertRedirect('/empleos/acme/seguimiento');

    // From another site, never.
    $this->withUnencryptedCookie('candidate_access', offerCookie(Candidate::query()->findOrFail($other->candidate_id)))
        ->post("/empleos/acme/seguimiento/ofertas/{$offer->id}/aceptar", [], ['Sec-Fetch-Site' => 'cross-site'])->assertForbidden();

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent);
});

it('HR can record acceptance with a signed letter', function (string $name, string $content, string $mime): void {
    $offer = offerSent($this->application);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), [
        'accept' => '1', 'answered_on' => '2026-11-27', 'letter' => UploadedFile::fake()->createWithContent($name, $content),
    ])->assertSessionHasNoErrors();

    $offer->refresh();
    $letter = CandidateFile::query()->sole();

    expect($offer->status)->toBe(OfferStatus::Accepted)
        ->and($offer->answered_by)->toBe("user:{$this->owner->id}")
        ->and($offer->answered_at?->toIso8601String())->toBe('2026-11-27T18:00:00+00:00')
        ->and($offer->accepted_ip)->toBeNull()
        ->and($offer->signed_letter_file_id)->toBe($letter->id)
        ->and($letter->kind)->toBe('offer_letter')
        ->and($letter->mime)->toBe($mime)
        ->and($letter->application_id)->toBe($this->application->id)
        ->and(AuditEntry::query()->where('event', 'recruitment.offer_answer_recorded')->sole()->metadata)
        ->toEqual(['application_id' => $this->application->id, 'version' => 1, 'status' => 'accepted', 'signed_letter' => true]);
    Storage::disk(config()->string('filesystems.recruitment_files'))->assertExists($letter->path);

    $this->get(route('tenant.recruitment.offers.letter', [$this->a, $offer->id]))->assertOk()->assertDownload($name);
    expect(AuditEntry::query()->where('event', 'recruitment.offer_letter_downloaded')->count())->toBe(1);
})->with([
    'a PDF' => ['carta.pdf', '%PDF-1.4 carta firmada', 'application/pdf'],
    'a photo' => ['carta.jpg', "\xFF\xD8\xFF\xE0 foto", 'image/jpeg'],
    'a scan' => ['carta.png', "\x89PNG\r\n\x1A\n escaneo", 'image/png'],
]);

it('HR records a decline by hand on an earlier day, without a letter', function (): void {
    $offer = offerSent($this->application, ['sent_at' => now()->subDays(2)]);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), ['accept' => '0', 'answered_on' => '2026-11-26'])->assertSessionHasNoErrors();

    expect($offer->refresh()->status)->toBe(OfferStatus::Declined)
        // The start of that day in Mexico City.
        ->and($offer->answered_at?->toIso8601String())->toBe('2026-11-26T06:00:00+00:00')
        ->and($offer->signed_letter_file_id)->toBeNull();
    $this->get(route('tenant.recruitment.offers.letter', [$this->a, $offer->id]))->assertNotFound();
});

it('a recorded answer must fall between the send and today, on an offer still sent', function (string $day, string $field): void {
    $offer = offerSent($this->application);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), ['accept' => '1', 'answered_on' => $day])->assertSessionHasErrors($field);

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent);
})->with([
    'before it was sent' => ['2026-11-20', 'answered_on'],
    'tomorrow' => ['2026-11-28', 'answered_on'],
]);

it('a letter that is not a document or a photo, or does not fit the plan, is a field error and nothing is kept', function (string $case): void {
    $offer = offerSent($this->application);

    if ($case === 'no room') {
        $this->mock(StorageGuard::class)->shouldReceive('admit')->andThrow(new StorageQuotaExceeded('full'));
    }

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), [
        'accept' => '1', 'answered_on' => '2026-11-27',
        'letter' => UploadedFile::fake()->createWithContent($case === 'no room' ? 'carta.pdf' : 'carta.txt', $case === 'no room' ? '%PDF-1.4 carta' : 'solo texto'),
    ])->assertSessionHasErrors(['letter' => $case === 'no room'
        ? 'Tu plan no tiene espacio para esta carta. Libera espacio o mejora tu plan.'
        : 'La carta debe ser un PDF, un documento de Word (.docx) o una foto JPG o PNG.']);

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent)
        ->and(CandidateFile::query()->count())->toBe(0);
})->with(['not a document', 'no room']);

it('no answer is recorded for an application no longer in the process', function (): void {
    $offer = offerSent($this->application);
    $this->application->update(['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), ['accept' => '1', 'answered_on' => '2026-11-27'])
        ->assertSessionHasErrors(['offer' => 'La postulación ya no sigue en el proceso.']);

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent);
});

it('a letter refused after it was stored leaves no file behind', function (): void {
    $offer = offerSent($this->application, ['status' => OfferStatus::Accepted]);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), [
        'accept' => '1', 'answered_on' => '2026-11-27', 'letter' => UploadedFile::fake()->createWithContent('carta.pdf', '%PDF-1.4 carta'),
    ])->assertSessionHasErrors('offer');

    expect(Storage::disk(config()->string('filesystems.recruitment_files'))->allFiles())->toBe([]);
});

it('withdrawing an offer does not move the stage back', function (): void {
    $this->application->update(['pipeline_stage_id' => offerStage($this->vacancy, StageType::Offer)]);
    $offer = offerSent($this->application);

    $this->post(route('tenant.recruitment.offers.withdraw', [$this->a, $offer->id]))->assertSessionHasNoErrors();

    expect($offer->refresh()->status)->toBe(OfferStatus::Withdrawn)
        ->and($this->application->refresh()->pipeline_stage_id)->toBe(offerStage($this->vacancy, StageType::Offer));
});

it('every transition is audited', function (): void {
    makeOffer($this, ['salary' => '23500']);
    $first = Offer::query()->sole();
    $this->post(route('tenant.recruitment.offers.approve', [$this->a, $first->id]));
    $this->post(route('tenant.recruitment.offers.send', [$this->a, $first->id]));
    $this->post(route('tenant.recruitment.offers.revise', [$this->a, $first->id]), offerForm());
    $second = Offer::query()->where('version', 2)->sole();
    $this->post(route('tenant.recruitment.offers.withdraw', [$this->a, $second->id]));
    makeOffer($this);
    $third = Offer::query()->where('version', 3)->sole();
    $this->post(route('tenant.recruitment.offers.send', [$this->a, $third->id]));
    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $third->id]), ['accept' => '1', 'answered_on' => '2026-11-27']);

    expect(offerAudits())->toBe([
        'recruitment.offer_drafted', 'recruitment.offer_submitted', 'recruitment.offer_approved', 'recruitment.offer_sent',
        'recruitment.offer_revised', 'recruitment.offer_submitted', 'recruitment.offer_withdrawn',
        'recruitment.offer_drafted', 'recruitment.offer_submitted', 'recruitment.offer_sent', 'recruitment.offer_answer_recorded',
    ])->and(AuditEntry::query()->where('event', 'recruitment.offer_submitted')->first()?->metadata)->toEqual([
        'application_id' => $this->application->id, 'version' => 1, 'status' => 'pending_approval',
        'reason' => "\$23,500.00\u{A0}MXN al mes sale del rango de la vacante (\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN), un 6.8 % arriba del tope.",
    ]);
});

it("B cannot touch A's offers (404)", function (): void {
    $offer = offerSent($this->application);
    $b = Tenant::factory()->create(['slug' => 'beta']);
    workIn($b);
    $this->actingAs(memberOf($b, TenantRole::Owner));

    expect(Offer::query()->find($offer->id))->toBeNull();

    $this->post(route('tenant.recruitment.offers.store', [$b, $this->application->id]), offerForm())->assertNotFound();
    $this->post(route('tenant.recruitment.offers.revise', [$b, $offer->id]), offerForm())->assertNotFound();
    foreach (['approve', 'send', 'withdraw'] as $step) {
        $this->post(route("tenant.recruitment.offers.{$step}", [$b, $offer->id]))->assertNotFound();
    }
    $this->post(route('tenant.recruitment.offers.answer', [$b, $offer->id]), ['accept' => '1', 'answered_on' => '2026-11-27'])->assertNotFound();
    $this->get(route('tenant.recruitment.offers.letter', [$b, $offer->id]))->assertNotFound();
    $this->get(route('tenant.recruitment.offers.index', [$b, 'offer' => $offer->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('selected', null)->where('counts.all', 0));

    workIn($this->a);
    expect($offer->refresh()->status)->toBe(OfferStatus::Sent)->and(Offer::query()->count())->toBe(1);
});

it('lists the offers by tab, searched by candidate or vacancy, with the one in focus and its versions', function (): void {
    $first = offerSent($this->application, ['status' => OfferStatus::Superseded]);
    $second = offerSent($this->application, ['version' => 2, 'salary_cents' => 2_350_000, 'status' => OfferStatus::PendingApproval, 'sent_at' => null]);
    $other = offerApplication(offerVacancy($this->a, ['title' => 'Analista de nómina', 'slug' => 'analista']), Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Karla Ibarra']));
    offerSent($other, ['expires_at' => now()->addDays(3)]);

    $this->get(route('tenant.recruitment.offers.index', [$this->a, 'offer' => $second->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('recruitment/offers')
            ->where('tab', 'all')
            ->where('counts', ['pending' => 1, 'sent' => 1, 'accepted' => 0, 'declined' => 0, 'all' => 2])
            ->has('offers.data', 2)
            ->where('selected.id', $second->id)
            ->where('selected.candidate', 'Abril Montemayor')
            ->where('selected.pay', "\$23,500.00\u{A0}MXN al mes")
            ->where('selected.approvalReason', "\$23,500.00\u{A0}MXN al mes sale del rango de la vacante (\$18,000.00\u{A0}MXN a \$22,000.00\u{A0}MXN), un 6.8 % arriba del tope.")
            ->where('selected.versions.0.version', 2)
            ->where('selected.versions.1', ['id' => $first->id, 'version' => 1, 'status' => 'superseded', 'line' => "\$14,000.00\u{A0}MXN al mes · inicio 11 dic"])
            ->where('canApprove', true));

    $this->get(route('tenant.recruitment.offers.index', [$this->a, 'tab' => 'sent']))
        ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)->where('offers.data.0.candidate', 'Karla Ibarra')->where('offers.data.0.note', 'Vence el 30 nov'));
    $this->get(route('tenant.recruitment.offers.index', [$this->a, 'q' => 'nómina']))
        ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)->where('offers.data.0.vacancy', 'Analista de nómina'));
    $this->get(route('tenant.recruitment.offers.index', [$this->a, 'q' => 'Abril']))
        ->assertInertia(fn (Assert $page) => $page->has('offers.data', 1)->where('offers.data.0.id', $second->id));
});

it('the offers page carries no answers of the candidates', function (): void {
    $this->application->update(['answers' => ['q1' => 'Respuesta muy privada']]);
    offerSent($this->application);

    expect(json_encode($this->get(route('tenant.recruitment.offers.index', $this->a))->assertOk()->inertiaProps()))->not->toContain('Respuesta muy privada');
});

it('whoever only sees recruitment gets the counts, never who nor how much', function (): void {
    $offer = offerSent($this->application);

    $props = $this->actingAs(memberOf($this->a, TenantRole::Viewer))->get(route('tenant.recruitment.offers.index', [$this->a, 'offer' => $offer->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('seesOffers', false)->where('counts.sent', 1)->has('offers.data', 0)->where('selected', null)->where('canManage', false))
        ->inertiaProps();

    expect(json_encode($props))->not->toContain('Abril')->not->toContain('14,000');
});

it('the board card says what its offer waits for', function (OfferStatus $status, ?string $expires, string $text): void {
    offerSent($this->application, ['status' => $status, ...($expires === null ? [] : ['expires_at' => $expires])]);

    $this->get(route('tenant.recruitment.vacancies.show', [$this->a, $this->vacancy->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('lanes.2.cards.0.next.text', $text));
})->with([
    'waiting for approval' => [OfferStatus::PendingApproval, null, 'Por aprobar'],
    'approved' => [OfferStatus::Approved, null, 'Oferta lista para enviar'],
    'sent' => [OfferStatus::Sent, '2026-12-01 05:59:59', 'Oferta enviada · vence el 30 nov'],
    'expired' => [OfferStatus::Sent, '2026-11-26 05:59:59', 'La oferta venció el 25 nov'],
    'withdrawn' => [OfferStatus::Withdrawn, null, 'Entrevista por agendar'],
]);

it('the board card of an accepted offer says so, with its check', function (): void {
    offerSent($this->application, ['status' => OfferStatus::Accepted]);

    $this->get(route('tenant.recruitment.vacancies.show', [$this->a, $this->vacancy->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('lanes.2.cards.0.next', ['text' => 'Aceptó la oferta', 'icon' => 'check']));
});

it('the page of the candidate offers «Hacer oferta» only while the application may get one', function (): void {
    $page = fn () => $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertOk();

    $page()->assertInertia(fn (Assert $page) => $page->where('canOffer', true)->where('offerId', null)->where('offerDraft.contractType', 'indefinite')->where('offerDraft.salaryUnit', 'MONTH'));

    $offer = offerSent($this->application);
    $page()->assertInertia(fn (Assert $page) => $page->where('offerDraft', null)->where('offerId', $offer->id)->where('offer.status', 'sent'));

    $offer->update(['status' => OfferStatus::Declined, 'answered_at' => now(), 'answered_by' => 'candidate']);
    $page()->assertInertia(fn (Assert $page) => $page->whereNot('offerDraft', null));
});

it('Humi counts the offers waiting for approval and those waiting for an answer, never who', function (): void {
    $vacancy = $this->vacancy;
    offerSent($this->application, ['status' => OfferStatus::PendingApproval, 'sent_at' => null]);
    offerSent(offerApplication($vacancy, Candidate::factory()->create(['tenant_id' => $this->a->id])));

    $standing = resolve(App\Modules\Recruitment\Contracts\RecruitmentStanding::class)->current();

    expect($standing->offersPendingApproval)->toBe(1)->and($standing->offersAwaitingAnswer)->toBe(1);

    $line = array_values(array_filter(toolCard(App\Modules\Assistant\Tools\GetComplianceOverview::class, assistantScopeIn($this->a))['rows'], fn (array $row): bool => $row['key'] === 'recruitment'))[0] ?? [];

    expect($line['summary'] ?? '')->toContain('1 oferta por aprobar.')->toContain('1 oferta por responder.')
        ->and(json_encode($line))->not->toContain('Abril');
});

// Each lock of an offer, one test apiece: removing the line lets the wrong step through.

it('guard: an offer already sent is not sent again', function (): void {
    $offer = offerSent($this->application);
    $sentAt = $offer->sent_at?->toIso8601String();

    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasErrors(['offer' => 'Esta oferta ya no se puede enviar.']);

    expect($offer->refresh()->sent_at?->toIso8601String())->toBe($sentAt)->and(AuditEntry::query()->where('event', 'recruitment.offer_sent')->count())->toBe(0);
    Notification::assertNothingSent();
});

it('guard: an approved offer whose day passed is not sent', function (): void {
    $offer = offerSent($this->application, ['status' => OfferStatus::Approved, 'sent_at' => null, 'expires_at' => now()->subMinute()]);

    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasErrors(['offer' => 'Su día de vencimiento ya pasó: haz una versión nueva con otro día.']);

    expect($offer->refresh()->status)->toBe(OfferStatus::Approved);
    Notification::assertNothingSent();
});

it('guard: an offer of an application out of the process is not sent', function (): void {
    $offer = offerSent($this->application, ['status' => OfferStatus::Approved, 'sent_at' => null]);
    $this->application->update(['disposition' => Disposition::Rejected, 'disposed_at' => now()]);

    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasErrors(['offer' => 'La postulación ya no sigue en el proceso.']);

    expect($offer->refresh()->status)->toBe(OfferStatus::Approved);
});

it('guard: a pipeline without an offer stage sends the offer without moving the application', function (): void {
    $vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'slug' => 'sin-oferta', 'salary_min_cents' => 1_800_000, 'salary_max_cents' => 2_200_000, 'salary_unit' => 'MONTH']);
    foreach ([StageType::Applied, StageType::Interview, StageType::Hired] as $position => $type) {
        PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $vacancy->id, 'pipeline_template_id' => null, 'type' => $type, 'position' => $position]);
    }
    $application = offerApplication($vacancy, Candidate::factory()->create(['tenant_id' => $this->a->id]));
    $offer = offerSent($application, ['status' => OfferStatus::Approved, 'sent_at' => null]);

    $this->post(route('tenant.recruitment.offers.send', [$this->a, $offer->id]))->assertSessionHasNoErrors();

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent)
        ->and($application->refresh()->pipeline_stage_id)->toBe(offerStage($vacancy, StageType::Interview))
        ->and(StageTransition::query()->count())->toBe(0);
});

it('guard: only a draft is submitted', function (): void {
    $offer = offerSent($this->application, ['status' => OfferStatus::Approved, 'sent_at' => null, 'salary_cents' => 2_350_000]);

    expect(fn () => resolve(SubmitOfferForApproval::class)->handle($offer, $this->owner->id))->toThrow(Illuminate\Validation\ValidationException::class, 'Esta oferta ya no es un borrador.');
    expect($offer->refresh()->status)->toBe(OfferStatus::Approved);
});

it('guard: an offer of an application out of the process gets no new version', function (): void {
    $offer = offerSent($this->application);
    $this->application->update(['disposition' => Disposition::Withdrawn, 'disposed_at' => now()]);

    $this->post(route('tenant.recruitment.offers.revise', [$this->a, $offer->id]), offerForm())->assertSessionHasErrors('offer');

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent)->and(Offer::query()->count())->toBe(1);
});

it('guard: a recorded answer after the last day to answer is refused', function (): void {
    // Sent two days ago; its last day was the 25th in Mexico City.
    $offer = offerSent($this->application, ['sent_at' => now()->subDays(2), 'expires_at' => '2026-11-26 05:59:59']);

    $this->post(route('tenant.recruitment.offers.answer', [$this->a, $offer->id]), ['accept' => '1', 'answered_on' => '2026-11-26'])
        ->assertSessionHasErrors(['answered_on' => 'Elige un día entre el envío de la oferta y su vencimiento.']);

    expect($offer->refresh()->status)->toBe(OfferStatus::Sent);
});

it('guard: an offer approved once is not approved again', function (): void {
    $first = memberOf($this->a, TenantRole::Hr);
    $offer = offerSent($this->application, ['status' => OfferStatus::Approved, 'sent_at' => null, 'approved_by_user_id' => $first->id]);

    $this->post(route('tenant.recruitment.offers.approve', [$this->a, $offer->id]))->assertSessionHasErrors(['offer' => 'Esta oferta ya no espera aprobación.']);

    expect($offer->refresh()->approved_by_user_id)->toBe($first->id)->and(AuditEntry::query()->where('event', 'recruitment.offer_approved')->count())->toBe(0);
});

it('guard: an application whose offer was accepted gets no new one', function (): void {
    offerSent($this->application, ['status' => OfferStatus::Accepted, 'answered_at' => now(), 'answered_by' => 'candidate']);

    makeOffer($this)->assertSessionHasErrors(['offer' => 'Esta postulación ya tiene una oferta: haz una versión nueva de esa.']);

    expect(Offer::query()->count())->toBe(1);
});

it('«Hacer oferta» starts from the floor of the vacancy\'s range and says the range under the salary', function (): void {
    $this->vacancy->update(['salary_min_cents' => 38_000, 'salary_max_cents' => 42_000, 'salary_unit' => 'DAY']);

    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('offerDraft.salary', 380)->where('offerDraft.salaryUnit', 'DAY')->where('offerDraft.range', "Rango de la vacante: \$380.00\u{A0}MXN a \$420.00\u{A0}MXN al día"));

    $this->vacancy->update(['salary_min_cents' => null, 'salary_max_cents' => null]);

    $this->get(route('tenant.recruitment.candidates.show', [$this->a, $this->candidate->id]))->assertOk()
        ->assertInertia(fn (Assert $page) => $page->where('offerDraft.salary', 0)->where('offerDraft.range', null));
});

it('the accepted offer of a hire leads to their onboarding file', function (): void {
    $employee = App\Modules\Organization\Models\Employee::factory()->create(['tenant_id' => $this->a->id]);
    $offer = offerSent($this->application, ['status' => OfferStatus::Accepted, 'answered_at' => now(), 'answered_by' => 'candidate']);
    $file = Database\Factories\Onboarding\OnboardingFileFactory::new()->createOne(['tenant_id' => $this->a->id, 'employee_id' => $employee->id]);
    $show = fn () => $this->get(route('tenant.recruitment.offers.index', [$this->a, 'tab' => 'all', 'offer' => $offer->id]))->assertOk();

    $show()->assertInertia(fn (Assert $page) => $page->where('selected.onboardingUrl', null));

    $this->application->update(['disposition' => Disposition::Hired, 'employee_id' => $employee->id, 'disposed_at' => now()]);
    $show()->assertInertia(fn (Assert $page) => $page->where('selected.onboardingUrl', route('tenant.onboarding.files.show', [$this->a, $file->id])));
});

it('words the probation of the contract by its days', function (int $days, string $says): void {
    expect(App\Modules\Recruitment\Support\OfferWording::contract(Offer::factory()->make(['contract_type' => 'indefinite', 'probation_days' => $days])))->toBe($says);
})->with([
    'none' => [0, 'Por tiempo indeterminado'],
    'one day' => [1, 'Por tiempo indeterminado, con 1 día de prueba'],
    'two days' => [2, 'Por tiempo indeterminado, con 2 días de prueba'],
]);

it('abbreviates every month of a short date', function (int $month, string $says): void {
    expect(App\Modules\Recruitment\Support\OfferWording::short(Carbon\CarbonImmutable::create(2027, $month, 15), isDate: true))->toBe("15 {$says}");
})->with([[1, 'ene'], [2, 'feb'], [3, 'mar'], [4, 'abr'], [5, 'may'], [6, 'jun'], [7, 'jul'], [8, 'ago'], [9, 'sep'], [10, 'oct'], [11, 'nov'], [12, 'dic']]);
