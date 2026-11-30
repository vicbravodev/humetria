<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\RectifyCandidateData;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\StageType;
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

mutates(RectifyCandidateData::class, RectifyCandidateDataRequest::class);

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


it('corrects the name and the phone a candidate asked to correct, answers them, and the bitácora names the fields, never their values', function (): void {
    $request = rightsRequest($this, DataRequestType::Rectification, ['details' => 'Mi segundo apellido es Villarreal y mi teléfono cambió.']);
    Log::spy();

    rectify($request, ['name' => ' Rogelio Cantú Villarreal ', 'mobile' => '81 9876 5432'])->assertRedirect()->assertSessionHasNoErrors();

    expect($this->rogelio->refresh()->only(['name', 'mobile', 'email']))->toBe(['name' => 'Rogelio Cantú Villarreal', 'mobile' => '+528198765432', 'email' => 'rogelio@example.com'])
        ->and($request->refresh()->only(['status', 'answered_by_user_id']))->toBe(['status' => 'answered', 'answered_by_user_id' => $this->owner->id]);
    $audit = AuditEntry::query()->where('event', 'recruitment.candidate_rectified')->sole();
    expect($audit->subject_id)->toBe($this->rogelio->id)->and($audit->metadata)->toEqual(['data_request_id' => $request->id, 'fields' => ['name', 'mobile']])
        ->and(json_encode(AuditEntry::query()->pluck('metadata')))->not->toContain('Villarreal')->not->toContain('9876');
    Log::shouldHaveReceived('info')->with('recruitment.candidate_rectified', ['candidate_id' => $this->rogelio->id, 'data_request_id' => $request->id, 'fields' => ['name', 'mobile']])->once();
    Notification::assertSentOnDemand(DataRequestAnswered::class, fn (DataRequestAnswered $mail, array $channels, Illuminate\Notifications\AnonymousNotifiable $to): bool => $to->routes['mail'] === 'rogelio@example.com');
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
