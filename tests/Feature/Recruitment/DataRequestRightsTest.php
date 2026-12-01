<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Recruitment\Actions\CancelCandidateData;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RectifyCandidateData;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Http\Requests\CancelCandidateDataRequest;
use App\Modules\Recruitment\Http\Requests\RectifyCandidateDataRequest;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\StageTransition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Notifications\DataRequestAnswered;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;

mutates(RectifyCandidateData::class, CancelCandidateData::class, RectifyCandidateDataRequest::class, CancelCandidateDataRequest::class, App\Modules\Recruitment\Support\PrivacyPage::class);

// «Corregir datos» and «Cancelar sus datos» (C-09, decided 2026-11-30): RH attends a rectification by correcting the name and
// the phone, never the email (the key of the person's link); an erasure, or an opposition to everything, blocks the person
// at once and the retention erases them after the block (LFPDPPP art. 25). Someone hired keeps their data while they work.
// The bitácora says what happened and to which fields, never a value nor what the person wrote.

beforeEach(function (): void {
    $this->travelTo('2026-11-30 18:00:00');
    Notification::fake();
    $this->a = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Aceros del Norte']);
    $this->actingAs($this->owner = memberOf($this->a, TenantRole::Owner));
    workIn($this->a);
    resolve(EnsureRecruitmentDefaults::class)->handle();
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->a->id, 'title' => 'Técnico electricista']);
    PipelineStage::factory()->create(['tenant_id' => $this->a->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Screening, 'position' => 0]);
    $this->rogelio = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Rogelio Cantú Villareal', 'email' => 'rogelio@example.com', 'mobile' => '+528112345678']);
});

function rightsRequest(object $test, DataRequestType $type, array $attributes = []): DataRequest
{
    return DataRequest::factory()->create(['tenant_id' => $test->a->id, 'candidate_id' => $test->rogelio->id, 'type' => $type, 'status' => 'open', ...$attributes]);
}

function rectify(DataRequest $request, array $data, string $tenant = 'acme'): TestResponse
{
    return test()->post(route('tenant.recruitment.privacy.rectify', [$tenant, $request->id]), $data);
}

function cancelData(DataRequest $request, string $tenant = 'acme'): TestResponse
{
    return test()->post(route('tenant.recruitment.privacy.cancel', [$tenant, $request->id]));
}

it('corrects the name and the phone a candidate asked to correct, answers them, and the bitácora names the fields, never their values', function (): void {
    $request = rightsRequest($this, DataRequestType::Rectification, ['details' => 'Mi segundo apellido es Villarreal y mi teléfono cambió.']);
    Log::spy();

    rectify($request, ['name' => ' Rogelio Cantú Villarreal ', 'mobile' => '81 9876 5432'])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->rogelio->refresh()->only(['name', 'mobile', 'email']))->toBe(['name' => 'Rogelio Cantú Villarreal', 'mobile' => '+528198765432', 'email' => 'rogelio@example.com'])
        ->and($request->refresh()->only(['status', 'answered_by_user_id']))->toBe(['status' => 'answered', 'answered_by_user_id' => $this->owner->id]);
    $audit = AuditEntry::query()->where('event', 'recruitment.candidate_rectified')->sole();
    expect($audit->subject_id)->toBe($this->rogelio->id)->and($audit->metadata)->toEqual(['data_request_id' => $request->id, 'fields' => ['name', 'mobile']])
        ->and(json_encode(AuditEntry::query()->pluck('metadata')))->not->toContain('Villarreal')->not->toContain('+528198765432');
    Log::shouldHaveReceived('info')->with('recruitment.candidate_rectified', ['candidate_id' => $this->rogelio->id, 'data_request_id' => $request->id, 'fields' => ['name', 'mobile']])->once();
    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $mail, array $channels, Illuminate\Notifications\AnonymousNotifiable $to): bool => $to->routes['mail'] === 'rogelio@example.com'
        && in_array('Corregimos sus datos como lo pidió.', $mail->toMail($to)->introLines, true));
    expect($request->outcome)->toBe('rectified');
});

it('answers a rectification whose data was already right, naming no field', function (): void {
    $request = rightsRequest($this, DataRequestType::Rectification);

    rectify($request, ['name' => 'Rogelio Cantú Villareal', 'mobile' => '+52 81 1234 5678'])->assertSessionHasNoErrors();

    expect(AuditEntry::query()->where('event', 'recruitment.candidate_rectified')->sole()->metadata)->toEqual(['data_request_id' => $request->id, 'fields' => []])
        ->and($request->refresh()->status)->toBe('answered');
});

it('lets the phone be taken away, and asks for a name and a valid phone', function (array $data, ?string $error): void {
    $request = rightsRequest($this, DataRequestType::Rectification);
    $response = rectify($request, $data);

    if ($error === null) {
        $response->assertSessionHasNoErrors();
        expect($this->rogelio->refresh()->mobile)->toBeNull();

        return;
    }

    $response->assertSessionHasErrors([$error]);
    expect($request->refresh()->status)->toBe('open')->and($this->rogelio->refresh()->name)->toBe('Rogelio Cantú Villareal');
})->with([
    'no phone' => [['name' => 'Rogelio Cantú', 'mobile' => ''], null],
    'no name' => [['name' => '  ', 'mobile' => '8112345678'], 'name'],
    'a name too long' => [['name' => str_repeat('a', 151), 'mobile' => '8112345678'], 'name'],
    'not a phone' => [['name' => 'Rogelio Cantú', 'mobile' => '12'], 'mobile'],
]);

it('corrects only through an open rectification of the company, for whoever attends the privacy of candidates', function (): void {
    $answered = rightsRequest($this, DataRequestType::Rectification, ['status' => 'answered', 'answered_at' => now()]);
    $access = rightsRequest($this, DataRequestType::Access);
    $other = Tenant::factory()->create(['slug' => 'otra']);
    $theirs = DataRequest::factory()->create(['tenant_id' => $other->id, 'candidate_id' => Candidate::factory()->create(['tenant_id' => $other->id])->id, 'type' => DataRequestType::Rectification, 'status' => 'open']);
    $data = ['name' => 'Otro Nombre', 'mobile' => ''];

    rectify($answered, $data)->assertNotFound();
    rectify($access, $data)->assertNotFound();
    rectify($theirs, $data)->assertNotFound();
    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    rectify(rightsRequest($this, DataRequestType::Rectification, ['status' => 'answered', 'answered_at' => now()->subDay()]), $data)->assertForbidden();

    expect($this->rogelio->refresh()->name)->toBe('Rogelio Cantú Villareal');
});

it('cancels the data a candidate asked to erase: answers them, blocks them today, withdraws what was still in process', function (DataRequestType $type): void {
    $request = rightsRequest($this, $type);
    $active = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->rogelio->id, 'vacancy_id' => $this->vacancy->id]);
    $ended = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->rogelio->id, 'vacancy_id' => Vacancy::factory()->open()->create(['tenant_id' => $this->a->id])->id, 'disposition' => Disposition::Rejected, 'disposed_at' => now()->subMonth()]);
    $cookie = (string) resolve(CandidateLinks::class)->cookie($this->rogelio->id)->getValue();
    Log::spy();

    cancelData($request)->assertRedirect()->assertSessionHasNoErrors();

    expect($this->rogelio->refresh()->blocked_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($request->refresh()->only(['status', 'answered_by_user_id', 'outcome']))->toBe(['status' => 'answered', 'answered_by_user_id' => $this->owner->id, 'outcome' => 'cancelled'])
        ->and($active->refresh()->disposition)->toBe(Disposition::Withdrawn)
        ->and($ended->refresh()->disposition)->toBe(Disposition::Rejected)
        ->and(StageTransition::query()->where('application_id', $active->id)->sole()->actor_key)->toBe('candidate');
    expect(AuditEntry::query()->where('event', 'recruitment.candidate_data_cancelled')->sole()->only(['subject_id', 'metadata']))
        ->toEqual(['subject_id' => $this->rogelio->id, 'metadata' => ['data_request_id' => $request->id, 'kind' => $type->value, 'applications_withdrawn' => 1, 'candidates' => 1]]);
    Log::shouldHaveReceived('info')->with('recruitment.candidate_data_cancelled', ['candidate_id' => $this->rogelio->id, 'data_request_id' => $request->id, 'applications_withdrawn' => 1, 'candidates' => 1])->once();
    // The answer still reaches them, though nobody sees them anymore; their link no longer opens.
    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $mail, array $channels, Illuminate\Notifications\AnonymousNotifiable $to): bool => $to->routes['mail'] === 'rogelio@example.com'
        && in_array('Cancelamos sus datos: ya no los usamos y los borraremos al terminar el periodo de bloqueo. Su enlace de seguimiento deja de abrir.', $mail->toMail($to)->introLines, true));
    test()->withUnencryptedCookie('candidate_access', $cookie)->get('/empleos/acme/seguimiento')->assertStatus(410);
})->with([DataRequestType::Cancellation, DataRequestType::Opposition]);

it('does not cancel the data of someone the company hired while they work there', function (): void {
    $request = rightsRequest($this, DataRequestType::Cancellation);
    $hired = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->rogelio->id, 'vacancy_id' => $this->vacancy->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()->subYear()]);

    cancelData($request)->assertSessionHasErrors(['request' => 'Trabaja en la empresa: sus datos no se cancelan mientras trabaje. Responde con la razón.']);
    expect($this->rogelio->refresh()->blocked_at)->toBeNull()->and($request->refresh()->status)->toBe('open');

    // Once they left, their data may go.
    $this->rogelio->update(['employment_ended_at' => now()->subMonth()]);
    cancelData($request)->assertSessionHasNoErrors();
    expect($this->rogelio->refresh()->blocked_at)->not->toBeNull()->and($hired->refresh()->disposition)->toBe(Disposition::Hired);
});

it('cancels only through an open erasure or opposition of the company, for whoever attends the privacy of candidates, once', function (): void {
    $access = rightsRequest($this, DataRequestType::Access);
    $rectification = rightsRequest($this, DataRequestType::Rectification);
    $request = rightsRequest($this, DataRequestType::Cancellation);

    cancelData($access)->assertNotFound();
    cancelData($rectification)->assertNotFound();
    $other = Tenant::factory()->create();
    $theirs = DataRequest::factory()->create(['tenant_id' => $other->id, 'candidate_id' => Candidate::factory()->create(['tenant_id' => $other->id])->id, 'type' => DataRequestType::Cancellation, 'status' => 'open']);
    cancelData($theirs)->assertNotFound();
    // Someone the retention already blocked keeps the day it did.
    $blocked = Candidate::factory()->create(['tenant_id' => $this->a->id, 'blocked_at' => now()->subWeek()]);
    $late = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $blocked->id, 'type' => DataRequestType::Cancellation, 'status' => 'open']);
    cancelData($late)->assertNotFound();
    rectify(DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $blocked->id, 'type' => DataRequestType::Rectification, 'status' => 'open']), ['name' => 'X', 'mobile' => ''])->assertNotFound();
    expect($blocked->refresh()->blocked_at?->toIso8601String())->toBe(now()->subWeek()->toIso8601String());

    cancelData($request)->assertSessionHasNoErrors();
    cancelData($request)->assertNotFound();
    expect(AuditEntry::query()->where('event', 'recruitment.candidate_data_cancelled')->count())->toBe(1);

    $this->actingAs(memberOf($this->a, TenantRole::Viewer));
    cancelData(rightsRequest($this, DataRequestType::Opposition))->assertForbidden();
});

it('«Privacidad» shows what each person asked in their words and offers what each kind takes', function (): void {
    $rectification = rightsRequest($this, DataRequestType::Rectification, ['details' => 'Mi teléfono cambió.', 'due_on' => '2026-12-01']);
    $opposition = rightsRequest($this, DataRequestType::Opposition, ['details' => 'Solo para esta vacante.', 'due_on' => '2026-12-02']);
    $luis = Candidate::factory()->create(['tenant_id' => $this->a->id, 'name' => 'Luis Pérez Gómez', 'email' => 'luis@example.com']);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $luis->id, 'vacancy_id' => $this->vacancy->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()->subYear()]);
    $works = DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $luis->id, 'type' => DataRequestType::Cancellation, 'status' => 'open', 'due_on' => '2026-12-03']);
    $gone = Candidate::factory()->create(['tenant_id' => $this->a->id, 'blocked_at' => now()]);
    DataRequest::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $gone->id, 'type' => DataRequestType::Rectification, 'status' => 'open', 'details' => 'Algo privado', 'due_on' => '2026-12-04']);

    App\Modules\Recruitment\Models\RecruitmentSetting::query()->update(['block_days' => 45]);

    $this->get(route('tenant.recruitment.privacy.index', 'acme'))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('blockDays', 45)
        ->where('requests.data.0.details', 'Mi teléfono cambió.')
        ->where('requests.data.0.person', ['name' => 'Rogelio Cantú Villareal', 'mobile' => '+528112345678'])
        ->where('requests.data.0.rectifyUrl', route('tenant.recruitment.privacy.rectify', ['acme', $rectification->id]))
        ->where('requests.data.0.cancelUrl', null)
        ->where('requests.data.1.details', 'Solo para esta vacante.')
        ->where('requests.data.1.person', null)
        ->where('requests.data.1.rectifyUrl', null)
        ->where('requests.data.1.cancelUrl', route('tenant.recruitment.privacy.cancel', ['acme', $opposition->id]))
        ->where('requests.data.1.works', false)
        ->where('requests.data.2.cancelUrl', null)
        ->where('requests.data.2.works', true)
        ->where('requests.data.3.details', null)
        ->where('requests.data.3.rectifyUrl', null));

    // Once answered, what they asked stays to read, and nothing is offered again.
    $rectification->update(['status' => 'answered', 'answered_at' => now(), 'delivered_at' => now()]);
    $this->get(route('tenant.recruitment.privacy.index', ['acme', 'tab' => 'answered']))->assertInertia(fn (Assert $page) => $page
        ->where('requests.data.0.details', 'Mi teléfono cambió.')
        ->where('requests.data.0.rectifyUrl', null)
        ->where('requests.data.0.person', null));
});

it('keeps the day of a block that started while RH was cancelling', function (): void {
    $request = rightsRequest($this, DataRequestType::Cancellation);
    $this->rogelio->update(['blocked_at' => now()->subHour()]);

    resolve(CancelCandidateData::class)->handle($request, $this->owner->id);

    expect($this->rogelio->refresh()->blocked_at?->toIso8601String())->toBe(now()->subHour()->toIso8601String());
});

it('cancels every ficha of the person\'s email, not only the one that asked: their link proves the inbox', function (): void {
    $request = rightsRequest($this, DataRequestType::Cancellation);
    $june = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'rogelio@example.com', 'possible_duplicate' => true]);
    $offered = Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $june->id, 'vacancy_id' => $this->vacancy->id]);
    $someoneElse = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'otra@example.com']);

    cancelData($request)->assertSessionHasNoErrors();

    expect($june->refresh()->blocked_at)->not->toBeNull()->and($offered->refresh()->disposition)->toBe(Disposition::Withdrawn)
        ->and($someoneElse->refresh()->blocked_at)->toBeNull()
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_data_cancelled')->sole()->metadata)
        ->toEqual(['data_request_id' => $request->id, 'kind' => 'cancellation', 'applications_withdrawn' => 1, 'candidates' => 2]);
});

it('refuses to cancel while any ficha of the email belongs to someone working in the company', function (): void {
    $request = rightsRequest($this, DataRequestType::Cancellation);
    $hired = Candidate::factory()->create(['tenant_id' => $this->a->id, 'email' => 'rogelio@example.com', 'possible_duplicate' => true]);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $hired->id, 'vacancy_id' => $this->vacancy->id, 'disposition' => Disposition::Hired, 'disposed_at' => now()->subYear()]);

    cancelData($request)->assertSessionHasErrors('request');

    expect($this->rogelio->refresh()->blocked_at)->toBeNull();
});

it('erases the cancelled person when the block ends, and the bitácora keeps that it was cancelled', function (): void {
    $request = rightsRequest($this, DataRequestType::Cancellation);
    Application::factory()->create(['tenant_id' => $this->a->id, 'candidate_id' => $this->rogelio->id, 'vacancy_id' => $this->vacancy->id]);
    $days = App\Modules\Recruitment\Models\RecruitmentSetting::query()->value('block_days');
    cancelData($request)->assertSessionHasNoErrors();

    $this->travel($days - 1)->days();
    dispatch_sync(new App\Modules\Recruitment\Jobs\DeleteBlockedCandidates);
    expect(Candidate::query()->whereKey($this->rogelio->id)->exists())->toBeTrue();

    $this->travel(1)->days();
    dispatch_sync(new App\Modules\Recruitment\Jobs\DeleteBlockedCandidates);

    expect(Candidate::query()->whereKey($this->rogelio->id)->exists())->toBeFalse()
        ->and(DataRequest::query()->whereKey($request->id)->exists())->toBeFalse()
        ->and(AuditEntry::query()->where('event', 'recruitment.candidate_data_cancelled')->where('subject_id', $this->rogelio->id)->exists())->toBeTrue();
});
