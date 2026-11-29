<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;

mutates(Invitation::class, Survey::class);

/** A fresh company, as the current one. */
function surveysSchemaCompany(): Tenant
{
    $tenant = Tenant::factory()->create();
    workIn($tenant);

    return $tenant;
}

it('creates an anonymous survey with its owner by default, or an identified one', function (): void {
    $tenant = surveysSchemaCompany();

    $anonymous = Survey::factory()->create(['tenant_id' => $tenant->id]);
    $identified = Survey::factory()->identified()->create(['tenant_id' => $tenant->id]);

    expect($anonymous->refresh()->mode)->toBe(SurveyMode::Anonymous)
        ->and($anonymous->owner_user_id)->toBeInt()
        ->and(Survey::factory()->anonymous()->create(['tenant_id' => $tenant->id])->mode)->toBe(SurveyMode::Anonymous)
        ->and($identified->refresh()->mode)->toBe(SurveyMode::Identified);
});

it('refuses a mode it does not know', function (): void {
    $tenant = surveysSchemaCompany();

    $survey = Survey::factory()->create(['tenant_id' => $tenant->id]);

    expect(fn () => DB::table('surveys')->where('id', $survey->id)->update(['mode' => 'public']))->toThrow(QueryException::class, 'surveys_mode_known');
});

it('knows whether its mode is locked', function (): void {
    $tenant = surveysSchemaCompany();

    expect(Survey::factory()->create(['tenant_id' => $tenant->id])->isModeLocked())->toBeFalse()
        ->and(Survey::factory()->create(['tenant_id' => $tenant->id, 'mode_locked_at' => now()])->isModeLocked())->toBeTrue();
});

it('keeps the survey visible when its creator is deleted, with no owner', function (): void {
    $tenant = surveysSchemaCompany();
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id]);

    User::query()->findOrFail($survey->owner_user_id)->delete();

    expect($survey->refresh()->owner_user_id)->toBeNull();
});

it('numbers the versions of a survey once each, and knows whether one is frozen', function (): void {
    $tenant = surveysSchemaCompany();
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id]);
    $first = SurveyVersion::factory()->for($survey)->frozen()->create(['tenant_id' => $survey->tenant_id, 'number' => 1]);
    $second = SurveyVersion::factory()->for($survey)->create(['tenant_id' => $survey->tenant_id, 'number' => 2]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'number' => 1]);

    expect($first->isFrozen())->toBeTrue()
        ->and($second->isFrozen())->toBeFalse()
        ->and($survey->versions()->pluck('number')->sort()->values()->all())->toBe([1, 2])
        ->and(fn () => SurveyVersion::factory()->for($survey)->create(['tenant_id' => $survey->tenant_id, 'number' => 2]))->toThrow(QueryException::class, 'survey_versions_survey_id_number_unique');
});

it('stores the definition of a version as given', function (): void {
    $tenant = surveysSchemaCompany();
    $definition = ['sections' => [['key' => 's1', 'title' => 'General', 'questions' => []]], 'fields' => []];

    expect(SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'definition' => $definition])->refresh()->definition)->toEqual($definition);
});

it('shares a survey with a member once, and drops the share when the member is deleted', function (): void {
    $tenant = surveysSchemaCompany();
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id]);
    $share = SurveyShare::factory()->for($survey)->create(['tenant_id' => $survey->tenant_id]);

    expect($survey->shares()->pluck('user_id')->all())->toBe([$share->user_id])
        ->and(fn () => SurveyShare::factory()->for($survey)->create(['tenant_id' => $survey->tenant_id, 'user_id' => $share->user_id]))->toThrow(QueryException::class, 'survey_shares_survey_id_user_id_unique');
});

it('drops the share when the member it was shared with is deleted', function (): void {
    $tenant = surveysSchemaCompany();
    $share = SurveyShare::factory()->create(['tenant_id' => $tenant->id]);

    User::query()->findOrFail($share->user_id)->delete();

    expect(SurveyShare::query()->count())->toBe(0);
});

it('creates a draft application by roster by default, and in each of its states', function (): void {
    $tenant = surveysSchemaCompany();
    $draft = Application::factory()->create(['tenant_id' => $tenant->id]);

    expect($draft->refresh()->status)->toBe(ApplicationStatus::Draft)
        ->and($draft->entry)->toBe(EntryChannel::Roster)
        ->and($draft->min_group)->toBeNull()
        ->and($draft->survey_id)->toBe($draft->version()->firstOrFail()->survey_id)
        ->and(Application::factory()->roster()->create(['tenant_id' => $tenant->id])->entry)->toBe(EntryChannel::Roster)
        ->and(Application::factory()->scheduled()->create(['tenant_id' => $tenant->id])->status)->toBe(ApplicationStatus::Scheduled)
        ->and(Application::factory()->open()->create(['tenant_id' => $tenant->id])->status)->toBe(ApplicationStatus::Open)
        ->and(Application::factory()->closed()->create(['tenant_id' => $tenant->id])->status)->toBe(ApplicationStatus::Closed);

    foreach ([Application::factory()->scheduled(), Application::factory()->open(), Application::factory()->closed()] as $factory) {
        $launched = $factory->create(['tenant_id' => $tenant->id]);

        expect($launched->min_group)->toBe(5)
            ->and($launched->version()->firstOrFail()->isFrozen())->toBeTrue()
            ->and($launched->closes_on->gte($launched->opens_on))->toBeTrue();
    }
});

it('gives an application by open link its public link, findable only by its hash', function (): void {
    $tenant = surveysSchemaCompany();

    $application = Application::factory()->openLink()->create(['tenant_id' => $tenant->id])->refresh();

    expect($application->entry)->toBe(EntryChannel::OpenLink)
        ->and($application->public_token_hash)->toBe(hash('sha256', Crypt::decryptString((string) $application->public_token_encrypted)))
        ->and(fn () => Application::factory()->create(['tenant_id' => $tenant->id, 'public_token_hash' => $application->public_token_hash]))->toThrow(QueryException::class, 'survey_applications_public_token_hash_unique');
});

it('lists the applications of a survey', function (): void {
    $tenant = surveysSchemaCompany();
    $application = Application::factory()->create(['tenant_id' => $tenant->id]);

    expect($application->survey()->firstOrFail()->applications()->pluck('id')->all())->toBe([$application->id]);
});

it('refuses an application that closes before it opens, and accepts one that opens and closes the same day', function (): void {
    $tenant = surveysSchemaCompany();

    Application::factory()->create(['tenant_id' => $tenant->id, 'opens_on' => '2026-12-03', 'closes_on' => '2026-12-03']);

    expect(fn () => Application::factory()->create(['tenant_id' => $tenant->id, 'opens_on' => '2026-12-03', 'closes_on' => '2026-12-02']))
        ->toThrow(QueryException::class, 'survey_applications_closes_after_opens');
});

it('refuses an application on a version of another survey of the same company', function (): void {
    $tenant = surveysSchemaCompany();
    $version = SurveyVersion::factory()->create(['tenant_id' => $tenant->id]);
    $other = Survey::factory()->create(['tenant_id' => $version->tenant_id]);

    expect(fn () => Application::factory()->create(['version_id' => $version->id, 'survey_id' => $other->id, 'tenant_id' => $version->tenant_id]))
        ->toThrow(QueryException::class, 'survey_applications_version_id_survey_id_tenant_id_foreign');
});

it('keeps the frozen minimum of people per group between 1 and 50', function (int $minimum, bool $accepted): void {
    $tenant = surveysSchemaCompany();
    $create = fn () => Application::factory()->open()->create(['tenant_id' => $tenant->id, 'min_group' => $minimum]);

    $accepted ? expect($create()->min_group)->toBe($minimum) : expect($create)->toThrow(QueryException::class, 'survey_applications_min_group_range');
})->with([[0, false], [1, true], [50, true], [51, false]]);

it('refuses a status or an entry it does not know, straight in the database', function (string $column, string $constraint): void {
    $tenant = surveysSchemaCompany();
    $application = Application::factory()->create(['tenant_id' => $tenant->id]);

    expect(fn () => DB::table('survey_applications')->where('id', $application->id)->update([$column => 'other']))
        ->toThrow(QueryException::class, $constraint);
})->with([['status', 'survey_applications_status_known'], ['entry', 'survey_applications_entry_known']]);

it('invites a person only once to the same application', function (): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id]);

    expect(fn () => Invitation::factory()->create(['tenant_id' => $tenant->id, 'application_id' => $invitation->application_id, 'employee_id' => $invitation->employee_id]))->toThrow(QueryException::class, 'survey_invitations_application_id_employee_id_unique');
});

it('refuses a channel, a tenure range or a status of the link it does not know', function (string $column, string $constraint): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id]);

    expect(fn () => DB::table('survey_invitations')->where('id', $invitation->id)->update([$column => 'sms']))
        ->toThrow(QueryException::class, $constraint);
})->with([
    ['invited_via', 'survey_invitations_invited_via_known'],
    ['tenure_band', 'survey_invitations_tenure_known'],
    ['invitation_status', 'survey_invitations_status_known'],
]);

it('marks as cancelled by the close only an invitation that was cancelled and not answered', function (array $state, bool $accepted): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id, ...$state]);
    $mark = fn () => DB::table('survey_invitations')->where('id', $invitation->id)->update(['cancelled_by_close' => true]);

    $accepted ? expect($mark())->toBe(1) : expect($mark)->toThrow(QueryException::class, 'survey_invitations_closed_is_cancelled');
})->with([
    'cancelled, unanswered' => [['cancelled' => true], true],
    'standing' => [[], false],
    'answered and cancelled' => [['cancelled' => true, 'answered' => true], false],
]);

it('derives the same link for an invitation every time, of its own and never the one of Clima y pulso', function (): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id]);

    expect($invitation->surveyToken())->toBe($invitation->surveyToken())
        ->and($invitation->surveyToken())->toBe(hash_hmac('sha256', "surveys-link:{$invitation->id}", config()->string('app.key')))
        ->and($invitation->surveyToken())->not->toBe(hash_hmac('sha256', "engagement-link:{$invitation->id}", config()->string('app.key')))
        ->and(Invitation::hashToken('abc'))->toBe(hash('sha256', 'abc'));
});

it('rotates the link of an invitation: the one that went out stops matching, and the new one is the stored hash', function (): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id]);
    $first = $invitation->surveyToken();

    $second = $invitation->rotateToken();
    $third = $invitation->rotateToken();

    $stored = $invitation->refresh();

    expect($second)->not->toBe($first)
        ->and($third)->not->toBe($second)
        ->and($stored->token_version)->toBe(2)
        ->and($stored->token_hash)->toBe(Invitation::hashToken($third))
        ->and($stored->surveyToken())->toBe($third)
        ->and($third)->toBe(hash_hmac('sha256', "surveys-link:{$invitation->id}:2", config()->string('app.key')));
});

it('leaves no hour behind when an invitation is marked answered', function (): void {
    $tenant = surveysSchemaCompany();
    $invitation = Invitation::factory()->create(['tenant_id' => $tenant->id]);

    $invitation->update(['answered' => true]);

    expect($invitation->refresh()->answered)->toBeTrue()
        ->and(Invitation::factory()->answered()->create(['tenant_id' => $tenant->id])->answered)->toBeTrue()
        ->and(Invitation::factory()->cancelled()->create(['tenant_id' => $tenant->id])->cancelled)->toBeTrue();
});
