<?php

declare(strict_types=1);

use App\Modules\Recruitment\Actions\AddCandidateManually;
use App\Modules\Recruitment\Actions\EnsureRecruitmentDefaults;
use App\Modules\Recruitment\Actions\MergeCandidates;
use App\Modules\Recruitment\Actions\SetWhatsAppConsent;
use App\Modules\Recruitment\Data\ManualApplicantData;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Http\Requests\WhatsAppConsentRequest;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Recruitment\Support\ApplicationTicket;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Http\Request;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Inertia\Testing\AssertableInertia as Assert;
use Symfony\Component\HttpFoundation\Cookie;

mutates(SetWhatsAppConsent::class, App\Modules\Recruitment\Actions\RectifyCandidateData::class, WhatsAppConsentRequest::class, MergeCandidates::class, App\Modules\Recruitment\Actions\Apply::class, App\Modules\Recruitment\Http\Requests\ApplyRequest::class, App\Modules\Recruitment\Support\CandidateStatusPage::class);

// The candidate decides whether the company's notices of their application reach them by WhatsApp (C-06, decision 5 of the
// design): a box of the public form, optional and unticked; RH never consents for them; they accept it or take it back
// from their personal link.

const WHATSAPP_BOX = 'Quiero recibir por WhatsApp los avisos de esta postulación (novedades, entrevistas y propuestas). Puedo darme de baja respondiendo STOP.';

const WHATSAPP_NOTICE = 'Si usted lo acepta, usaremos su celular para enviarle por WhatsApp, desde el número de Humetría, avisos de su postulación: novedades, entrevistas y propuestas. Puede retirar este consentimiento en su página de seguimiento o respondiendo STOP.';

beforeEach(function (): void {
    $this->travelTo('2026-11-27 18:00:00');
    Storage::fake(config()->string('filesystems.recruitment_files'));
    Notification::fake();
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    workIn($this->tenant);
    resolve(EnsureRecruitmentDefaults::class)->handle()->update(['privacy_notice_version' => 3]);
    $this->vacancy = Vacancy::factory()->open()->create(['tenant_id' => $this->tenant->id, 'slug' => 'tecnico', 'title' => 'Técnico electricista']);
    PipelineStage::factory()->create(['tenant_id' => $this->tenant->id, 'vacancy_id' => $this->vacancy->id, 'pipeline_template_id' => null, 'type' => StageType::Applied, 'name' => 'Postulación', 'position' => 0]);
});

/** The public form, filled as a person does, with the box of WhatsApp when asked. */
function whatsAppApply(Vacancy $vacancy, array $overrides = []): TestResponse
{
    $ticket = resolve(ApplicationTicket::class)->issue($vacancy->id);
    test()->travel(30)->seconds();

    return test()->post("/empleos/acme/{$vacancy->slug}", [
        'ticket' => $ticket,
        'name' => 'Rogelio Cantú',
        'email' => 'rogelio@example.com',
        'mobile' => '81 1234 5678',
        'cv' => UploadedFile::fake()->createWithContent('cv.pdf', (string) file_get_contents(base_path('tests/Fixtures/recruitment/cv.pdf'))),
        'consent_process' => '1',
        ...$overrides,
    ], ['Accept' => 'application/json', 'Sec-Fetch-Site' => 'same-origin']);
}

/** @return Illuminate\Database\Eloquent\Builder<CandidateConsent> */
function whatsAppConsents(): Illuminate\Database\Eloquent\Builder
{
    return CandidateConsent::query()->withoutGlobalScopes()->where('purpose', ConsentPurpose::WhatsApp);
}

/** The cookie of the candidate's personal link, as «Ver mi postulación» opens it. */
function whatsAppSignedIn(Candidate $candidate): string
{
    $path = (string) parse_url(resolve(CandidateLinks::class)->issue($candidate), PHP_URL_PATH);
    $response = test()->post($path, [], ['Sec-Fetch-Site' => 'same-origin']);

    return (string) collect($response->headers->getCookies())->sole(fn (Cookie $cookie): bool => $cookie->getName() === 'candidate_access')->getValue();
}

function whatsAppChoose(?string $cookie, ?string $given, string $site = 'same-origin', string $company = 'acme'): TestResponse
{
    $data = $given === null ? [] : ['consent_whatsapp' => $given];

    return test()->withUnencryptedCookie('candidate_access', $cookie ?? '')->post("/empleos/{$company}/seguimiento/whatsapp", $data, ['Sec-Fetch-Site' => $site]);
}

function whatsAppPage(string $cookie): TestResponse
{
    return test()->withUnencryptedCookie('candidate_access', $cookie)->get('/empleos/acme/seguimiento');
}

function whatsAppCandidate(array $attributes = []): Candidate
{
    $candidate = Candidate::factory()->create(['tenant_id' => test()->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', ...$attributes]);
    Application::factory()->create(['tenant_id' => test()->tenant->id, 'candidate_id' => $candidate->id, 'vacancy_id' => test()->vacancy->id]);

    return $candidate;
}

it('applying with the box keeps the consent to WhatsApp under the current notice', function (): void {
    whatsAppApply($this->vacancy, ['consent_whatsapp' => '1'])->assertSuccessful();

    $consent = whatsAppConsents()->sole();
    expect($consent->notice_version)->toBe(3)
        ->and($consent->revoked_at)->toBeNull()
        ->and($consent->candidate_id)->toBe(Candidate::query()->withoutGlobalScopes()->where('email', 'rogelio@example.com')->value('id'));
});

it('the box is optional and unticked: without it, or without a mobile, nothing of WhatsApp is kept', function (array $form): void {
    whatsAppApply($this->vacancy, $form)->assertSuccessful();

    expect(whatsAppConsents()->exists())->toBeFalse()
        ->and(CandidateConsent::query()->withoutGlobalScopes()->where('purpose', ConsentPurpose::Process)->exists())->toBeTrue();
})->with([
    'not ticked' => [[]],
    'ticked without a mobile' => [['consent_whatsapp' => '1', 'mobile' => '']],
]);

it('RH never consents for the person: one added by hand gets no WhatsApp until they accept it', function (): void {
    resolve(AddCandidateManually::class)->handle($this->vacancy, new ManualApplicantData('Rogelio Cantú', 'rogelio@example.com', '+528112345678', Source::query()->firstOrFail()->id, null, null), 1);

    expect(whatsAppConsents()->exists())->toBeFalse();
    whatsAppPage(whatsAppSignedIn(Candidate::query()->sole()))
        ->assertInertia(fn (Assert $page) => $page->where('whatsApp', ['hasMobile' => true, 'given' => false, 'url' => route('careers.status.whatsapp', 'acme')]));
});

it('accepts and takes back the WhatsApp notices from the personal link, once each', function (): void {
    $candidate = whatsAppCandidate();
    $cookie = whatsAppSignedIn($candidate);
    Log::spy();

    whatsAppChoose($cookie, '1')->assertRedirect('/empleos/acme/seguimiento');
    whatsAppChoose($cookie, '1')->assertRedirect('/empleos/acme/seguimiento');

    $consent = whatsAppConsents()->sole();
    expect($consent->only(['candidate_id', 'notice_version']))->toBe(['candidate_id' => $candidate->id, 'notice_version' => 3])
        ->and($consent->given_at->toIso8601String())->toBe(now()->toIso8601String());
    whatsAppPage($cookie)->assertInertia(fn (Assert $page) => $page->where('whatsApp.given', true));
    Log::shouldHaveReceived('info')->with('recruitment.whatsapp_consent_changed', ['candidate_id' => $candidate->id, 'given' => true])->once();

    $this->travel(1)->hour();
    $cookie = whatsAppSignedIn($candidate);
    whatsAppChoose($cookie, '0')->assertRedirect('/empleos/acme/seguimiento');
    whatsAppChoose($cookie, '0')->assertRedirect('/empleos/acme/seguimiento');

    expect(whatsAppConsents()->sole()->revoked_at?->toIso8601String())->toBe(now()->toIso8601String());
    whatsAppPage($cookie)->assertInertia(fn (Assert $page) => $page->where('whatsApp.given', false));
    Log::shouldHaveReceived('info')->with('recruitment.whatsapp_consent_changed', ['candidate_id' => $candidate->id, 'given' => false])->once();

    // Accepting again is a new consent of the current notice; the revoked one stays as history.
    whatsAppChoose($cookie, '1');
    expect(whatsAppConsents()->count())->toBe(2)
        ->and(whatsAppConsents()->whereNull('revoked_at')->count())->toBe(1);
});

it('without a mobile there is nothing to accept, and the page says so', function (): void {
    $cookie = whatsAppSignedIn(whatsAppCandidate(['mobile' => null]));

    whatsAppChoose($cookie, '1')->assertRedirect('/empleos/acme/seguimiento');

    expect(whatsAppConsents()->exists())->toBeFalse();
    whatsAppPage($cookie)->assertInertia(fn (Assert $page) => $page->where('whatsApp.hasMobile', false)->where('whatsApp.given', false));
});

it('takes the choice only from this site, with the candidate\'s cookie and an answer', function (): void {
    $cookie = whatsAppSignedIn(whatsAppCandidate());

    whatsAppChoose($cookie, '1', site: 'cross-site')->assertForbidden();
    whatsAppChoose(null, '1')->assertRedirect('/empleos/acme/seguimiento');
    whatsAppChoose('not-a-cookie', '1')->assertRedirect('/empleos/acme/seguimiento');

    expect(whatsAppConsents()->exists())->toBeFalse();
});

it('changes nothing without a clear answer', function (?string $answer): void {
    $candidate = whatsAppCandidate();
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::WhatsApp]);
    $cookie = whatsAppSignedIn($candidate);
    Log::spy();

    whatsAppChoose($cookie, $answer)->assertRedirect();

    expect(whatsAppConsents()->whereNull('revoked_at')->count())->toBe(1);
    Log::shouldNotHaveReceived('info', ['recruitment.whatsapp_consent_changed', Mockery::any()]);
})->with(['missing' => [null], 'not a yes or a no' => ['quizá']]);

it('the address resolves to its own route, not to a vacancy', function (): void {
    expect(Route::getRoutes()->match(Request::create('/empleos/acme/seguimiento/whatsapp', 'POST'))->getName())->toBe('careers.status.whatsapp');
});

it('a merge keeps the person\'s latest decision: a later revocation wins over an older consent of the other', function (): void {
    $target = whatsAppCandidate();
    $source = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', 'possible_duplicate' => true]);
    $consent = fn (Candidate $candidate, int $givenDaysAgo, ?int $revokedDaysAgo = null) => CandidateConsent::factory()->create([
        'tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::WhatsApp,
        'given_at' => now()->subDays($givenDaysAgo), 'revoked_at' => $revokedDaysAgo === null ? null : now()->subDays($revokedDaysAgo),
    ]);
    $consent($target, 10, 1);
    $consent($source, 5);

    resolve(MergeCandidates::class)->handle($source, $target, 1);

    expect(whatsAppConsents()->where('candidate_id', $target->id)->count())->toBe(2)
        ->and(whatsAppConsents()->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(whatsAppConsents()->pluck('revoked_at')->map->toIso8601String()->unique()->all())->toBe([now()->subDay()->toIso8601String()]);
});

it('a merge keeps a later consent over an older revocation', function (): void {
    $target = whatsAppCandidate();
    $source = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', 'possible_duplicate' => true]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $target->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDays(10), 'revoked_at' => now()->subDays(8)]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $source->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDays(2)]);

    resolve(MergeCandidates::class)->handle($source, $target, 1);

    expect(whatsAppConsents()->where('candidate_id', $target->id)->whereNull('revoked_at')->count())->toBe(1);
});

it('the form and the default privacy notice say it in the approved words', function (): void {
    expect(RecruitmentDefaults::privacyNotice('Acme Industrial S.A. de C.V.', 'Acme Industrial', 'rh@acme.example'))->toContain(WHATSAPP_NOTICE)
        ->and((string) file_get_contents(resource_path('js/components/recruitment/careers-apply-consents.tsx')))->toContain(WHATSAPP_BOX);
});

it('taking it back reaches every ficha of their email; accepting, only the one of the link', function (): void {
    $candidate = whatsAppCandidate();
    $duplicate = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', 'possible_duplicate' => true]);
    $cookie = whatsAppSignedIn($candidate);

    whatsAppChoose($cookie, '1');
    expect(whatsAppConsents()->pluck('candidate_id')->all())->toBe([$candidate->id]);

    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $duplicate->id, 'purpose' => ConsentPurpose::WhatsApp]);
    whatsAppChoose($cookie, '0');

    expect(whatsAppConsents()->whereNull('revoked_at')->exists())->toBeFalse()
        ->and(whatsAppConsents()->count())->toBe(2);
});

it('different mobiles: the consent of the source does not pass to the number of the target', function (): void {
    $target = whatsAppCandidate(['mobile' => '+528199999999']);
    $source = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', 'possible_duplicate' => true]);
    $mine = CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $target->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDays(9)]);
    $theirs = CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $source->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDays(2)]);

    resolve(MergeCandidates::class)->handle($source, $target, 1);

    expect($theirs->fresh()?->revoked_at?->toIso8601String())->toBe(now()->toIso8601String())
        ->and($mine->fresh()?->revoked_at)->toBeNull();
});

it('a source whose mobile the target takes keeps its consent', function (?string $mobile, bool $valid): void {
    $target = whatsAppCandidate(['mobile' => null]);
    $source = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => $mobile, 'possible_duplicate' => true]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $source->id, 'purpose' => ConsentPurpose::WhatsApp]);

    resolve(MergeCandidates::class)->handle($source, $target, 1);

    expect(whatsAppConsents()->whereNull('revoked_at')->exists())->toBe($valid);
})->with(['the target takes the source\'s mobile' => ['+528112345678', true]]);

it('on the same instant a revocation wins the merge', function (): void {
    $target = whatsAppCandidate();
    $source = Candidate::factory()->create(['tenant_id' => $this->tenant->id, 'email' => 'rogelio@example.com', 'mobile' => '+528112345678', 'possible_duplicate' => true]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $source->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDay()]);
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $target->id, 'purpose' => ConsentPurpose::WhatsApp, 'given_at' => now()->subDays(5), 'revoked_at' => now()->subDay()]);

    resolve(MergeCandidates::class)->handle($source, $target, 1);

    expect(whatsAppConsents()->whereNull('revoked_at')->exists())->toBeFalse();
});

it('a rectified mobile takes back the consent given for the old number; the same number keeps it', function (string $mobile, bool $valid): void {
    $candidate = whatsAppCandidate();
    CandidateConsent::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'purpose' => ConsentPurpose::WhatsApp]);
    $request = App\Modules\Recruitment\Models\DataRequest::factory()->create(['tenant_id' => $this->tenant->id, 'candidate_id' => $candidate->id, 'type' => App\Modules\Recruitment\Enums\DataRequestType::Rectification, 'status' => 'open']);

    resolve(App\Modules\Recruitment\Actions\RectifyCandidateData::class)->handle($request, 'Rogelio Cantú', $mobile, App\Models\User::factory()->create()->id);

    expect(whatsAppConsents()->whereNull('revoked_at')->exists())->toBe($valid);
})->with([
    'another number' => ['+528199999999', false],
    'the same number' => ['+528112345678', true],
]);
