<?php

declare(strict_types=1);

use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\SurveysWorkerSection;
use App\Modules\Tenancy\Actions\RevokeModule;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\WorkerAccess\Contracts\WorkerSection;
use App\Modules\WorkerAccess\Data\WorkerIdentity;
use App\Modules\WorkerAccess\Data\WorkerSectionLink;
use App\Modules\WorkerAccess\Support\WorkerSections;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

mutates(SurveysWorkerSection::class);

/*
 * «Encuestas pendientes» in the person's start (`/me/{slug}`): while they have an invitation to an open application they
 * have not answered, it leads to the first one's personal link, the same one their message carries (derived, never
 * rotated here, so the message keeps working). It names no survey and says nothing of what they answered elsewhere.
 */
beforeEach(function (): void {
    $this->travelTo(CarbonImmutable::parse('2027-03-02 18:00:00', 'UTC'));
    $this->tenant = surveysCompany();
    workIn($this->tenant);
    $this->ana = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana López']);
});

/** An application of the company open from 2027-03-01 to 2027-03-08, of a survey with a name nobody in the start may read. */
function surveysPortalApplication(array $overrides = [], SurveyMode $mode = SurveyMode::Anonymous): Application
{
    $survey = Survey::factory()->create(['tenant_id' => test()->tenant->id, 'mode' => $mode, 'name' => 'ZZ-Clima de Monterrey', 'mode_locked_at' => now()]);
    $version = SurveyVersion::factory()->frozen()->create([
        'tenant_id' => test()->tenant->id,
        'survey_id' => $survey->id,
        'definition' => validSurveyDefinition($mode === SurveyMode::Anonymous ? 'anonymous-training' : 'identified-every-extra'),
    ]);

    return Application::factory()->open()->create([
        'tenant_id' => test()->tenant->id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'name' => 'ZZ-Aplicación de marzo',
        'opens_on' => '2027-03-01',
        'closes_on' => '2027-03-08',
        ...$overrides,
    ]);
}

/** The invitation of `$employeeId` (Ana by default) to `$application`, with its link sent; returns the link's token beside it. */
function surveysPortalInvitation(Application $application, array $overrides = [], ?string $employeeId = null): array
{
    $invitation = Invitation::factory()->create(['tenant_id' => $application->tenant_id, 'application_id' => $application->id, 'employee_id' => $employeeId ?? test()->ana->id, ...$overrides]);
    $token = $invitation->surveyToken();
    $invitation->update(['token_hash' => Invitation::hashToken($token)]);

    return [$invitation, $token];
}

/** @return array<string, mixed>|null The surveys card of Ana's start, or null when there is none. */
function surveysCard(): ?array
{
    enteredAs(test()->ana->id);
    $card = null;
    test()->get(route('worker.pending', test()->tenant->slug))->assertOk()->assertInertia(function (Assert $page) use (&$card): void {
        $card = collect($page->toArray()['props']['frame']['sections'])->firstWhere('key', 'custom_surveys');
    });

    return $card;
}

it('offers the pending surveys at the personal link of the first invitation, with how many wait', function (): void {
    surveysPortalInvitation(surveysPortalApplication(), ['invited_at' => now()]);
    [, $first] = surveysPortalInvitation(surveysPortalApplication(), ['invited_at' => now()->subHour()]);

    expect(surveysCard())->toBe([
        'key' => 'custom_surveys',
        'label' => 'Encuestas pendientes',
        'description' => 'Contéstelas antes de que cierren',
        'href' => route('surveys.respond.show', $first),
        'pending' => 2,
    ]);
});

it('says that the survey lives on the web, so the app opens it outside', function (): void {
    surveysPortalInvitation(surveysPortalApplication());

    expect(resolve(SurveysWorkerSection::class)->for(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana López'))?->external)->toBeTrue();
});

it('leads to a link that works, and leaves the link of the message alive: it never rotates it', function (): void {
    [$invitation, $token] = surveysPortalInvitation(surveysPortalApplication());

    surveysCard();
    $card = surveysCard();

    expect($card['href'] ?? null)->toBe(route('surveys.respond.show', $token))
        ->and($invitation->refresh()->token_version)->toBe(0)
        ->and($invitation->token_hash)->toBe(Invitation::hashToken($token));
    $this->get(route('surveys.respond.show', $token))->assertOk();
});

it('leads to the new link once the mail took over from WhatsApp and rotated it', function (): void {
    [$invitation] = surveysPortalInvitation(surveysPortalApplication());
    $rotated = $invitation->rotateToken();

    expect(surveysCard()['href'] ?? null)->toBe(route('surveys.respond.show', $rotated));
});

it('says the same, naming no survey, whatever the mode of the survey', function (SurveyMode $mode): void {
    surveysPortalInvitation(surveysPortalApplication(mode: $mode));

    $card = surveysCard();

    expect($card)->toMatchArray(['label' => 'Encuestas pendientes', 'description' => 'Contéstelas antes de que cierren'])
        ->and(json_encode($card, JSON_THROW_ON_ERROR))->not->toContain('ZZ-');
})->with([SurveyMode::Anonymous, SurveyMode::Identified]);

it('counts only what still waits for the person', function (): void {
    surveysPortalInvitation(surveysPortalApplication(), ['answered' => true]);
    surveysPortalInvitation(surveysPortalApplication(), ['cancelled' => true]);
    [, $waiting] = surveysPortalInvitation(surveysPortalApplication());

    expect(surveysCard())->toMatchArray(['pending' => 1, 'href' => route('surveys.respond.show', $waiting)]);
});

it('offers nothing when no invitation waits for the person', function (Closure $arrange): void {
    $arrange();

    expect(surveysCard())->toBeNull();
})->with([
    'no invitation' => [fn () => null],
    'answered' => [fn () => surveysPortalInvitation(surveysPortalApplication(), ['answered' => true])],
    'cancelled' => [fn () => surveysPortalInvitation(surveysPortalApplication(), ['cancelled' => true])],
    'closed' => [fn () => surveysPortalInvitation(surveysPortalApplication(['status' => ApplicationStatus::Closed]))],
    'scheduled' => [fn () => surveysPortalInvitation(surveysPortalApplication(['status' => ApplicationStatus::Scheduled, 'opens_on' => '2027-03-05']))],
    'its last day is over, not yet closed' => [fn () => surveysPortalInvitation(surveysPortalApplication(['opens_on' => '2027-02-20', 'closes_on' => '2027-03-01']))],
    'its link not sent yet' => [fn () => Invitation::factory()->create(['tenant_id' => test()->tenant->id, 'application_id' => surveysPortalApplication()->id, 'employee_id' => test()->ana->id, 'invitation_status' => null])],
    'someone else\'s' => [fn () => surveysPortalInvitation(surveysPortalApplication(), employeeId: Employee::factory()->create(['tenant_id' => test()->tenant->id])->id)],
]);

it('takes it away the moment the person answers, the invitation is cancelled or the application closes', function (Closure $change): void {
    [$invitation] = surveysPortalInvitation(surveysPortalApplication());
    expect(surveysCard())->not->toBeNull();

    $change($invitation);

    expect(surveysCard())->toBeNull();
})->with([
    'answered' => [fn (Invitation $invitation) => $invitation->update(['answered' => true])],
    'cancelled' => [fn (Invitation $invitation) => $invitation->update(['cancelled' => true])],
    'closed' => [fn (Invitation $invitation) => $invitation->application?->update(['status' => ApplicationStatus::Closed])],
]);

it('offers nothing to a company without the module or blocked, even with an invitation waiting', function (Closure $stop): void {
    surveysPortalInvitation(surveysPortalApplication());

    $stop($this->tenant);

    expect(resolve(SurveysWorkerSection::class)->for(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana López')))->toBeNull();
})->with([
    'without the module' => [fn (Tenant $tenant) => resolve(RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    'blocked' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
]);

it('offers nothing to the person of a company that never had the module', function (): void {
    $other = Tenant::factory()->create();
    workIn($other);
    $this->tenant = $other;
    $this->ana = Employee::factory()->create(['tenant_id' => $other->id]);
    surveysPortalInvitation(surveysPortalApplication());

    expect(surveysCard())->toBeNull();
});

it('goes in the start after the climate and pulse survey, before the vacations', function (): void {
    $link = fn (string $key): WorkerSection => new readonly class($key) implements WorkerSection
    {
        public function __construct(private string $key) {}

        public function for(WorkerIdentity $person): WorkerSectionLink
        {
            return new WorkerSectionLink($this->key, $this->key, '', '/');
        }
    };
    $sections = new WorkerSections([$link('vacations'), $link('custom_surveys'), $link('engagement')]);

    expect(array_map(fn (WorkerSectionLink $section): string => $section->key, $sections->for(new WorkerIdentity($this->tenant->id, $this->ana->id, 'Acme', 'Ana López'))))
        ->toBe(['engagement', 'custom_surveys', 'vacations']);
});
