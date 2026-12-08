<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\SaveNoticeTopics;
use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Data\NoticeTopicSetting;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Actions\SaveNoticeMutes;
use App\Modules\WorkerAccess\Contracts\NoticeMutes;
use App\Modules\WorkerAccess\Http\Controllers\Api\NoticesController;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppSessions;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Testing\TestResponse;
use Tests\Support\SoftDeviceKey;

mutates(NoticesController::class);

/* «Mis avisos» in the app (contract docs/api/firmas.md §3): the same topics and rules as the portal's. */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 15:00:00', 'UTC'));
    $this->tenant = Tenant::factory()->create(['trade_name' => 'Acme', 'slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'name' => 'Ana Sol', 'mobile' => '+528112344321']);
    $phone = new SoftDeviceKey;
    $key = WorkerCredential::factory()->appPhone()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'public_key' => $phone->publicKey()]);
    $this->token = AppSessions::open($key)['token'];
});

/** @param  array<string, mixed>|null  $body */
function noticesApi(string $method = 'GET', ?array $body = null): TestResponse
{
    return test()->json($method, '/api/worker/v1/companies/acme/notices', $body ?? [], ['X-App-Version' => '1.0.0', 'Authorization' => 'Bearer '.test()->token]);
}

/** @return list<NoticeTopic> */
function appMutedOf(string $employeeId): array
{
    return resolve(NoticeMutes::class)->mutedTopics($employeeId);
}

it('gives the topics sent by WhatsApp, what the person muted and may mute, and only the end of their mobile', function (): void {
    resolve(SaveNoticeTopics::class)->handle($this->tenant->id, [new NoticeTopicSetting(NoticeTopic::Expenses, true, false), new NoticeTopicSetting(NoticeTopic::Onboarding, false, true)], null);
    resolve(SaveNoticeMutes::class)->handle($this->ana->id, [NoticeTopic::Leave]);

    $read = noticesApi()->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect($read->json())->toBe([
        'mobileEnding' => '4321',
        'topics' => [
            ['topic' => 'attendance', 'label' => 'Asistencia', 'muted' => false, 'canMute' => true],
            ['topic' => 'leave', 'label' => 'Vacaciones', 'muted' => true, 'canMute' => true],
            ['topic' => 'expenses', 'label' => 'Gastos', 'muted' => false, 'canMute' => false],
            ['topic' => 'approvals', 'label' => 'Le toca aprobar', 'muted' => false, 'canMute' => false],
            ['topic' => 'documents', 'label' => 'Documentos y políticas', 'muted' => false, 'canMute' => false],
            ['topic' => 'survey_results', 'label' => 'Encuestas (resultados)', 'muted' => false, 'canMute' => true],
            ['topic' => 'wellbeing', 'label' => 'Bienestar', 'muted' => false, 'canMute' => false],
        ],
    ]);
});

it('offers nothing to a person without a mobile: their notices go by mail', function (): void {
    $this->ana->update(['mobile' => null]);

    expect(noticesApi()->assertOk()->json())->toBe(['mobileEnding' => null, 'topics' => []]);
});

it('saves what the person muted and gives back what they read', function (): void {
    $saved = noticesApi('PUT', ['muted' => ['leave', 'survey_results']])->assertOk()->assertHeader('Cache-Control', 'no-store, private');

    expect(appMutedOf($this->ana->id))->toEqualCanonicalizing([NoticeTopic::Leave, NoticeTopic::SurveyResults])
        ->and($saved->json('topics.1'))->toBe(['topic' => 'leave', 'label' => 'Vacaciones', 'muted' => true, 'canMute' => true])
        ->and($saved->json('mobileEnding'))->toBe('4321');

    noticesApi('PUT', ['muted' => []])->assertOk();

    expect(appMutedOf($this->ana->id))->toBe([]);
});

it('ignores a topic the person may not mute', function (): void {
    noticesApi('PUT', ['muted' => ['approvals', 'survey_invitations', 'leave']])->assertOk();

    expect(appMutedOf($this->ana->id))->toBe([NoticeTopic::Leave]);
});

it('takes only known topics, once each', function (mixed $muted): void {
    noticesApi('PUT', ['muted' => $muted])->assertUnprocessable()->assertExactJson(['code' => 'invalid_request']);

    expect(appMutedOf($this->ana->id))->toBe([]);
})->with([
    'an unknown topic' => [['leave', 'lunch']],
    'a topic twice' => [['leave', 'leave']],
    'not a list' => ['leave'],
]);

it('saves nothing without a recent proof', function (): void {
    $this->travel(6)->minutes();

    noticesApi('PUT', ['muted' => ['leave']])->assertForbidden()->assertJsonPath('code', 'proof_required');
    noticesApi()->assertOk();

    expect(appMutedOf($this->ana->id))->toBe([]);
});

it('says nothing of another person', function (): void {
    $luis = EmployeeFactory::new()->createOne(['tenant_id' => $this->tenant->id, 'mobile' => '+528119998877']);
    resolve(SaveNoticeMutes::class)->handle($luis->id, [NoticeTopic::Attendance]);

    $read = noticesApi()->assertOk();

    expect($read->json('topics.0.muted'))->toBeFalse()->and($read->json('mobileEnding'))->not->toBe('8877');
});
