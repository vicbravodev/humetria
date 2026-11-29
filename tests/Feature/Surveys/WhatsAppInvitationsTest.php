<?php

declare(strict_types=1);

use App\Modules\Messaging\Contracts\InvitationLinks;
use App\Modules\Messaging\Data\InvitationReference;
use App\Modules\Messaging\Support\TemplateRegistry;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\Employee;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Jobs\SendInvitations;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Notifications\SurveyInvitation;
use App\Modules\Surveys\Support\InvitationComposer;
use App\Modules\Surveys\Support\SurveyInvitationLinks;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Messaging\DeliveryFactory;
use Illuminate\Bus\PendingBatch;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Bus;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\RateLimiter;

mutates(InvitationComposer::class, SurveyInvitation::class, SurveyInvitationLinks::class);

/*
 * An invitation of an application by roster goes by WhatsApp when the company puts WhatsApp first and the person has a phone:
 * a template by mode that never names the survey, the personal link in its button. Messaging follows it by its invitation type.
 */

it('lets messaging_deliveries follow the two survey invitation types of an application, and nothing made up', function (string $type): void {
    $delivery = DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => InvitationReference::SURVEY_APPLICATION]);

    expect($delivery->invitation_type)->toBe($type)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => 'survey_invitation_other', 'source_type' => InvitationReference::SURVEY_APPLICATION])))->toThrow(QueryException::class)
        ->and(fn () => DB::transaction(fn () => DeliveryFactory::new()->create(['invitation_type' => $type, 'source_type' => 'survey_other'])))->toThrow(QueryException::class);
})->with(['survey_invitation_anonymous', 'survey_invitation_identified']);

it('keeps the types of the other modules followed', function (): void {
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::WORKER_ACCESS_LINK, 'source_type' => InvitationReference::WORKER_ACCESS]);
    DeliveryFactory::new()->create(['invitation_type' => InvitationReference::ENGAGEMENT_INVITATION, 'source_type' => InvitationReference::ENGAGEMENT_SURVEY]);

    expect(App\Modules\Messaging\Models\Delivery::query()->count())->toBe(2);
});

beforeEach(function (): void {
    Notification::fake();
    RateLimiter::clear('survey-invitations');
    // 03:00 UTC of the 2nd is still the 1st in Mexico: the application runs from 2027-03-01 to 2027-03-08.
    $this->travelTo(CarbonImmutable::parse('2027-03-02 03:00:00', 'UTC'));
});

/** A survey of `$tenant` in `$mode` with a valid definition, and its draft application by roster to the whole company. */
function waSurveysApplication(Tenant $tenant, SurveyMode $mode = SurveyMode::Anonymous): Application
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => ownerOf($tenant)->id, 'mode' => $mode, 'name' => 'Encuesta secreta de capacitación']);
    $version = SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'definition' => validSurveyDefinition()]);

    return Application::factory()->roster()->create([
        'tenant_id' => $tenant->id, 'survey_id' => $survey->id, 'version_id' => $version->id, 'name' => 'Grupo del turno nocturno',
        'opens_on' => '2027-03-01', 'closes_on' => '2027-03-08', 'field_values' => ['f_course01' => 'Seguridad en almacén'],
        'audience' => ['work_center_ids' => [], 'area_ids' => []],
    ]);
}

/**
 * `$count` people of `$tenant`, each with their own email and phone.
 *
 * @return Illuminate\Support\Collection<int, Employee>
 */
function waSurveysPeople(Tenant $tenant, int $count): Illuminate\Support\Collection
{
    $plant = WorkCenter::factory()->for($tenant)->create();
    $area = Area::factory()->create(['tenant_id' => $tenant->id]);

    return Employee::factory()->count($count)->create(['tenant_id' => $tenant->id, 'work_center_id' => $plant->id, 'area_id' => $area->id])->values()
        ->each(fn (Employee $employee, int $i) => $employee->update(['mobile' => '+52818687'.str_pad((string) (5700 + $i), 4, '0', STR_PAD_LEFT), 'email' => "persona{$i}@example.test"]));
}

/** Launches `$application` and runs every job of its batch. */
function waSurveysLaunch(Application $application): Application
{
    Bus::fake();
    $launched = resolve(LaunchApplication::class)->handle($application);
    $jobs = [];
    Bus::assertBatched(function (PendingBatch $batch) use (&$jobs): bool {
        $jobs = $batch->jobs->all();

        return true;
    });
    foreach ($jobs as $job) {
        expect($job)->toBeInstanceOf(SendInvitations::class);
        $job->handle();
    }

    return $launched;
}

it('names, in every message, its invitation by the mode of the survey and the application it is for', function (SurveyMode $mode, string $type): void {
    $tenant = surveysCompany();
    workIn($tenant);
    waSurveysPeople($tenant, 5);
    $application = waSurveysLaunch(waSurveysApplication($tenant, $mode));
    $ids = Invitation::query()->pluck('id')->all();

    Notification::assertSentOnDemandTimes(SurveyInvitation::class, 5);
    Notification::assertSentOnDemand(SurveyInvitation::class, function (SurveyInvitation $mail) use ($ids, $application, $type): bool {
        $reference = $mail->deliveryReference();

        return $reference !== null && $reference->type === $type && in_array($reference->id, $ids, true)
            && $reference->sourceType === InvitationReference::SURVEY_APPLICATION && $reference->sourceId === $application->id;
    });
})->with([
    [SurveyMode::Anonymous, 'survey_invitation_anonymous'],
    [SurveyMode::Identified, 'survey_invitation_identified'],
]);

/** What this module tells Messaging for an invitation of the given type, as the WhatsApp job asks it. */
function waSurveysLinks(string $type): InvitationLinks
{
    app()->forgetScopedInstances();

    return collect(app()->tagged(InvitationLinks::TAG))->sole(fn (InvitationLinks $links): bool => $links->type() === $type);
}

describe('what Messaging is told when it sends', function (): void {
    beforeEach(function (): void {
        $this->tenant = surveysCompany();
        $this->tenant->update(['trade_name' => 'Autopartes del Bajío']);
        workIn($this->tenant->refresh());
        waSurveysPeople($this->tenant, 5);
    });

    it('gives the phone, the template of its mode, the company and the last day, and the personal link: never the survey, the application nor a field', function (SurveyMode $mode, string $type, string $template): void {
        waSurveysLaunch(waSurveysApplication($this->tenant, $mode));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();

        $answer = waSurveysLinks($type)->whatsApp($invitation->id);

        expect($answer?->mobile)->toBe(Employee::query()->findOrFail($invitation->employee_id)->mobile)
            ->and($answer->template)->toBe($template)
            ->and($answer->template)->toBe((new TemplateRegistry)->forInvitation($type)->key)
            ->and($answer->bodyParameters)->toBe(['Autopartes del Bajío', '8 de marzo'])
            ->and($answer->buttonSuffix)->toBe($invitation->surveyToken())
            ->and(json_encode($answer, JSON_THROW_ON_ERROR))->not->toContain('secreta')->not->toContain('nocturno')->not->toContain('almac');
    })->with([
        [SurveyMode::Anonymous, 'survey_invitation_anonymous', 'custom_survey_invite_anonymous_v1'],
        [SurveyMode::Identified, 'survey_invitation_identified', 'custom_survey_invite_identified_v1'],
    ]);

    it('tells nothing once the invitation no longer waits, or for an invitation of the other mode', function (): void {
        $application = waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();
        $links = fn (): InvitationLinks => waSurveysLinks('survey_invitation_anonymous');
        expect($links()->whatsApp($invitation->id))->not->toBeNull()
            ->and(waSurveysLinks('survey_invitation_identified')->whatsApp($invitation->id))->toBeNull()
            ->and($links()->whatsApp((string) Illuminate\Support\Str::uuid()))->toBeNull();

        $invitation->update(['answered' => true]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $invitation->update(['answered' => false, 'cancelled' => true]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $invitation->update(['cancelled' => false]);
        $application->update(['status' => ApplicationStatus::Closed]);
        expect($links()->whatsApp($invitation->id))->toBeNull();
        $application->update(['status' => ApplicationStatus::Open]);
        expect($links()->whatsApp($invitation->id))->not->toBeNull();
        // 06:00 UTC of the 9th is 00:00 in Mexico, the first second after its last day.
        $this->travelTo(CarbonImmutable::parse('2027-03-09 05:59:59', 'UTC'));
        expect($links()->whatsApp($invitation->id))->not->toBeNull();
        $this->travelTo(CarbonImmutable::parse('2027-03-09 06:00:00', 'UTC'));
        expect($links()->whatsApp($invitation->id))->toBeNull();
    });

    it('tells nothing for a person who lost their mobile or left the roster', function (): void {
        waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();
        $person = Employee::query()->findOrFail($invitation->employee_id);
        $mobile = $person->mobile;

        $person->update(['mobile' => null]);
        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
        $person->update(['mobile' => $mobile, 'deactivated_at' => now()]);
        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
    });

    it('tells nothing while the company is blocked or without the module', function (Closure $stop): void {
        waSurveysLaunch(waSurveysApplication($this->tenant));
        $invitation = Invitation::query()->orderBy('id')->firstOrFail();

        $stop($this->tenant);
        workIn($this->tenant->refresh());

        expect(waSurveysLinks('survey_invitation_anonymous')->whatsApp($invitation->id))->toBeNull();
    })->with([
        'suspended' => [fn (Tenant $tenant) => $tenant->update(['restriction' => 'suspended', 'restriction_reason' => 'Prueba', 'restricted_at' => now()])],
        'without the module' => [fn (Tenant $tenant) => resolve(App\Modules\Tenancy\Actions\RevokeModule::class)->handle($tenant, 'custom_surveys', 'Fin del piloto', superadmin())],
    ]);
});
