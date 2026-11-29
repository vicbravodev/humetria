<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\CloseVacancy;
use App\Modules\Recruitment\Actions\OpenVacancy;
use App\Modules\Recruitment\Actions\PauseVacancy;
use App\Modules\Recruitment\Enums\CriterionKind;
use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Jobs\NotifyJobIndex;
use App\Modules\Recruitment\Models\JobCriterion;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\GoogleJobIndex;
use App\Modules\Recruitment\Support\JobIndex;
use App\Modules\Recruitment\Support\NullJobIndex;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Queue;

mutates(GoogleJobIndex::class, NotifyJobIndex::class, NullJobIndex::class);

const TOKEN_URL = 'https://oauth2.googleapis.com/token';
const PUBLISH_URL = 'https://indexing.googleapis.com/v3/urlNotifications:publish';

beforeEach(function (): void {
    $key = openssl_pkey_new(['private_key_bits' => 2048, 'private_key_type' => OPENSSL_KEYTYPE_RSA]);
    openssl_pkey_export($key, $private);
    $this->publicKey = openssl_pkey_get_details($key)['key'];
    config(['recruitment.google_indexing.credentials_json' => json_encode(['type' => 'service_account', 'client_email' => 'indexer@humetria.iam.gserviceaccount.com', 'private_key' => $private])]);

    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
});

/** A vacancy ready to go out (R4: an indispensable criterion and its salary range). */
function indexableVacancy(Tenant $tenant, array $attributes = []): Vacancy
{
    $vacancy = Vacancy::factory()->create(['tenant_id' => $tenant->id, 'slug' => 'tecnico', 'salary_min_cents' => 1_000_000, 'salary_max_cents' => 1_200_000, 'salary_unit' => 'MONTH', ...$attributes]);
    JobCriterion::factory()->create(['tenant_id' => $tenant->id, 'vacancy_id' => $vacancy->id, 'kind' => CriterionKind::Required]);

    return $vacancy;
}

function fakeGoogle(int $publishStatus = 200): void
{
    Http::fake([
        TOKEN_URL => Http::response(['access_token' => 'ya29.token', 'expires_in' => 3599, 'token_type' => 'Bearer']),
        PUBLISH_URL => Http::response($publishStatus === 200 ? ['urlNotificationMetadata' => []] : ['error' => ['code' => $publishStatus]], $publishStatus),
    ]);
}

function base64UrlDecode(string $part): string
{
    return (string) base64_decode(strtr($part, '-_', '+/'), true);
}

it('opening a vacancy queues URL_UPDATED and closing queues URL_DELETED', function (): void {
    Queue::fake();
    $vacancy = indexableVacancy($this->tenant);

    resolve(OpenVacancy::class)->handle($vacancy);
    resolve(CloseVacancy::class)->handle($vacancy->refresh(), 'Se cubrió', 1);

    Queue::assertPushed(NotifyJobIndex::class, 2);
    Queue::assertPushed(NotifyJobIndex::class, fn (NotifyJobIndex $job): bool => $job->url === url('/empleos/acme/tecnico') && $job->type === 'URL_UPDATED' && $job instanceof Illuminate\Contracts\Queue\ShouldQueueAfterCommit);
    Queue::assertPushed(NotifyJobIndex::class, fn (NotifyJobIndex $job): bool => $job->url === url('/empleos/acme/tecnico') && $job->type === 'URL_DELETED');
});

it('pausing a vacancy queues URL_DELETED: its page answers 410 until it opens again', function (): void {
    Queue::fake();
    $vacancy = indexableVacancy($this->tenant);
    resolve(OpenVacancy::class)->handle($vacancy);

    resolve(PauseVacancy::class)->handle($vacancy->refresh());

    Queue::assertPushed(NotifyJobIndex::class, fn (NotifyJobIndex $job): bool => $job->type === 'URL_DELETED');
});

it('tells Google nothing of a vacancy only for the company\'s own people', function (): void {
    Queue::fake();
    $vacancy = indexableVacancy($this->tenant, ['audience' => VacancyAudience::Internal]);

    resolve(OpenVacancy::class)->handle($vacancy);
    resolve(CloseVacancy::class)->handle($vacancy->refresh(), 'Se cubrió', 1);

    Queue::assertNothingPushed();
});

it('tells Google nothing of a vacancy of the demo company: its jobs are fictitious', function (): void {
    Queue::fake();
    $demo = Tenant::factory()->demo()->create(['slug' => 'demo-alba']);
    workIn($demo);
    $vacancy = indexableVacancy($demo);

    resolve(OpenVacancy::class)->handle($vacancy);
    resolve(CloseVacancy::class)->handle($vacancy->refresh(), 'Se cubrió', 1);

    Queue::assertNotPushed(NotifyJobIndex::class);
});

it('signs in as the service account and sends the notification with its token', function (string $type): void {
    fakeGoogle();

    $type === 'URL_UPDATED'
        ? resolve(JobIndex::class)->published('https://humetria.test/empleos/acme/tecnico')
        : resolve(JobIndex::class)->removed('https://humetria.test/empleos/acme/tecnico');

    Http::assertSentInOrder([
        function (ClientRequest $request): bool {
            [$header, $claims, $signature] = explode('.', (string) $request['assertion']);
            $claims = json_decode(base64UrlDecode($claims), true);

            return $request->url() === TOKEN_URL
                && $request->method() === 'POST'
                && $request['grant_type'] === 'urn:ietf:params:oauth:grant-type:jwt-bearer'
                && json_decode(base64UrlDecode($header), true) === ['alg' => 'RS256', 'typ' => 'JWT']
                && $claims['iss'] === 'indexer@humetria.iam.gserviceaccount.com'
                && $claims['scope'] === 'https://www.googleapis.com/auth/indexing'
                && $claims['aud'] === TOKEN_URL
                && $claims['exp'] - $claims['iat'] === 3600
                && openssl_verify("{$header}.".explode('.', (string) $request['assertion'])[1], base64UrlDecode($signature), $this->publicKey, OPENSSL_ALGO_SHA256) === 1;
        },
        fn (ClientRequest $request): bool => $request->url() === PUBLISH_URL
            && $request->method() === 'POST'
            && $request->hasHeader('Authorization', 'Bearer ya29.token')
            && $request->data() === ['url' => 'https://humetria.test/empleos/acme/tecnico', 'type' => $type],
    ]);
})->with(['URL_UPDATED', 'URL_DELETED']);

it('sends the notification when the vacancy opens, through the queue', function (): void {
    fakeGoogle();

    resolve(OpenVacancy::class)->handle(indexableVacancy($this->tenant));

    Http::assertSent(fn (ClientRequest $request): bool => $request->url() === PUBLISH_URL && $request->data() === ['url' => url('/empleos/acme/tecnico'), 'type' => 'URL_UPDATED']);
});

it('without credentials nothing is sent', function (?string $credentials): void {
    config(['recruitment.google_indexing.credentials_json' => $credentials]);
    Http::fake();

    expect(resolve(JobIndex::class))->toBeInstanceOf(NullJobIndex::class);

    $vacancy = indexableVacancy($this->tenant);
    resolve(OpenVacancy::class)->handle($vacancy);
    resolve(CloseVacancy::class)->handle($vacancy->refresh(), 'Se cubrió', 1);

    Http::assertNothingSent();
})->with([null, '', '{"type":"service_account"}', 'not json']);

it('a Google error is logged as recruitment.job_index_failed and retried, never shown to HR', function (): void {
    fakeGoogle(publishStatus: 500);
    Log::spy();
    $owner = memberOf($this->tenant, TenantRole::Owner);
    $vacancy = indexableVacancy($this->tenant);

    $this->actingAs($owner)->post(route('tenant.recruitment.vacancies.open', [$this->tenant, $vacancy->id]))
        ->assertRedirect()
        ->assertSessionHasNoErrors();

    expect($vacancy->refresh()->status->value)->toBe('open');
    Log::shouldHaveReceived('warning')->with('recruitment.job_index_failed', Mockery::on(fn (array $context): bool => $context['type'] === 'URL_UPDATED' && $context['status'] === 500));

    $job = (new NotifyJobIndex(url('/empleos/acme/tecnico'), 'URL_UPDATED'))->withFakeQueueInteractions();
    $job->handle(resolve(JobIndex::class));

    $job->assertReleased();
    expect($job->tries)->toBe(3)->and($job->backoff)->toBe([60, 300]);
});
