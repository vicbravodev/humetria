<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Surveys\Actions\ShareSurvey;
use App\Modules\Surveys\Actions\UnshareSurvey;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Http\Requests\ManagesSurvey;
use App\Modules\Surveys\Http\Requests\ShareSurveyRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\SurveyAccess;
use App\Modules\Surveys\Support\SurveyClock;
use App\Modules\Tenancy\Actions\CreateCompanyRole;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Database\Events\QueryExecuted;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Spatie\Permission\PermissionRegistrar;

mutates(SurveyAccess::class, ShareSurvey::class, UnshareSurvey::class, ManagesSurvey::class, ShareSurveyRequest::class);

/*
 * SurveyAccess is the only rule of who sees and who manages a survey: the owner of the company and whoever has
 * view-all-surveys see every one; anyone else, the ones they made and the ones shared with them. Managing asks for
 * manage-surveys and, besides, being the owner of the company, its creator or having it shared. A survey one cannot see is a
 * 404, the same as another company's; one seen but not managed, a 403.
 */

/** A survey of `$tenant` made by `$creator`, with its version 1 a draft. */
function accessSurvey(Tenant $tenant, ?User $creator = null): Survey
{
    $survey = Survey::factory()->create(['tenant_id' => $tenant->id, 'owner_user_id' => ($creator ?? memberOf($tenant, TenantRole::Hr))->id]);
    SurveyVersion::factory()->create(['tenant_id' => $tenant->id, 'survey_id' => $survey->id]);

    return $survey;
}

function shareSurveyWith(Survey $survey, User $user): void
{
    SurveyShare::factory()->create(['tenant_id' => $survey->tenant_id, 'survey_id' => $survey->id, 'user_id' => $user->id]);
}

/** @return list<string> the ids of the surveys `$user` sees, in `$tenant` */
function surveysSeenBy(Tenant $tenant, User $user): array
{
    workIn($tenant);

    return resolve(SurveyAccess::class)->visible($user)->orderBy('id')->pluck('id')->all();
}

/** A draft application by open link of `$survey`, from today in Mexico, on its version 1 with a valid definition: one it can launch. */
function accessDraftApplication(Survey $survey): Application
{
    $version = $survey->versions()->sole();
    $version->update(['definition' => validSurveyDefinition()]);

    return Application::factory()->create([
        'tenant_id' => $survey->tenant_id,
        'survey_id' => $survey->id,
        'version_id' => $version->id,
        'entry' => EntryChannel::OpenLink,
        'opens_on' => SurveyClock::today()->toDateString(),
        'closes_on' => SurveyClock::today()->addWeek()->toDateString(),
    ]);
}

/**
 * The write routes that act on one survey, with what each sends: those of later tasks join here.
 *
 * @return array<string, array{string, string, Closure(Survey): array<string, mixed>, Closure(Survey): array<string, mixed>}>
 */
function surveyWriteRoutes(): array
{
    return [
        'save the draft' => ['put', 'tenant.surveys.builder.save', fn (Survey $survey): array => ['version' => $survey->versions()->sole()->id], fn (): array => ['definition' => validSurveyDefinition()]],
        'start a new version' => ['post', 'tenant.surveys.versions.store', fn (Survey $survey): array => [], function (Survey $survey): array {
            $survey->versions()->update(['frozen_at' => now()]);

            return [];
        }],
        'duplicate it' => ['post', 'tenant.surveys.duplicate', fn (): array => [], fn (): array => ['name' => 'Copia', 'mode' => 'anonymous']],
        'change its mode' => ['put', 'tenant.surveys.mode', fn (): array => [], fn (): array => ['mode' => 'identified']],
        'share it' => ['post', 'tenant.surveys.shares.store', fn (): array => [], fn (Survey $survey): array => ['user_id' => memberOf(tenantOf($survey->tenant_id), TenantRole::Viewer)->id]],
        'stop sharing it' => ['delete', 'tenant.surveys.shares.destroy', function (Survey $survey): array {
            shareSurveyWith($survey, $viewer = memberOf(tenantOf($survey->tenant_id), TenantRole::Viewer));

            return ['user' => $viewer->id];
        }, fn (): array => []],
        'create an application' => ['post', 'tenant.surveys.applications.store', fn (): array => [], fn (): array => ['name' => 'Monterrey', 'entry' => 'open_link', 'opens_on' => now()->addDay()->toDateString(), 'closes_on' => now()->addDays(8)->toDateString()]],
        'launch an application' => ['post', 'tenant.surveys.applications.launch', fn (Survey $survey): array => ['application' => accessDraftApplication($survey)->id], fn (): array => []],
        'close an application' => ['post', 'tenant.surveys.applications.close', function (Survey $survey): array {
            $application = accessDraftApplication($survey);
            $application->update(['status' => 'open', 'min_group' => 5]);

            return ['application' => $application->id];
        }, fn (): array => []],
        'extend an application' => ['post', 'tenant.surveys.applications.extend', function (Survey $survey): array {
            $application = accessDraftApplication($survey);
            $application->update(['status' => 'open', 'min_group' => 5]);

            return ['application' => $application->id];
        }, fn (): array => ['closes_on' => SurveyClock::today()->addMonth()->toDateString()]],
        'open the new-application form' => ['get', 'tenant.surveys.applications.create', fn (): array => [], fn (): array => []],
        'count the audience' => ['get', 'tenant.surveys.audience', fn (): array => [], fn (): array => []],
        'edit a draft' => ['get', 'tenant.surveys.applications.edit', fn (Survey $survey): array => ['application' => accessDraftApplication($survey)->id], fn (): array => []],
        'update a draft' => ['put', 'tenant.surveys.applications.update', fn (Survey $survey): array => ['application' => accessDraftApplication($survey)->id], fn (): array => ['name' => 'Monterrey', 'entry' => 'open_link', 'opens_on' => SurveyClock::today()->addDay()->toDateString(), 'closes_on' => SurveyClock::today()->addDays(8)->toDateString()]],
        'delete a draft' => ['delete', 'tenant.surveys.applications.destroy', fn (Survey $survey): array => ['application' => accessDraftApplication($survey)->id], fn (): array => []],
        'open modo tableta' => ['post', 'tenant.surveys.applications.kiosk', function (Survey $survey): array {
            $application = accessDraftApplication($survey);
            $application->update(['status' => 'open', 'min_group' => 5, 'entry' => 'open_link', 'opens_on' => SurveyClock::today()->subDay()->toDateString(), 'closes_on' => SurveyClock::today()->addDay()->toDateString()]);

            return ['application' => $application->id];
        }, fn (): array => []],
    ];
}

beforeEach(function (): void {
    $this->tenant = surveysCompany();
});

describe('who sees a survey', function (): void {
    it('shows a member the surveys they made and the ones shared with them, and no other', function (): void {
        $hr = memberOf($this->tenant, TenantRole::Hr);
        $mine = accessSurvey($this->tenant, $hr);
        $shared = accessSurvey($this->tenant);
        shareSurveyWith($shared, $hr);
        $alien = accessSurvey($this->tenant);
        workIn($this->tenant);
        $access = resolve(SurveyAccess::class);

        expect(surveysSeenBy($this->tenant, $hr))->toEqualCanonicalizing([$mine->id, $shared->id])
            ->and($access->canSee($hr, $mine))->toBeTrue()
            ->and($access->canSee($hr, $shared))->toBeTrue()
            ->and($access->canSee($hr, $alien))->toBeFalse();
    });

    it('shows every survey to the owner of the company and to whoever has view-all-surveys', function (Closure $who): void {
        $surveys = [accessSurvey($this->tenant)->id, accessSurvey($this->tenant)->id];

        expect(surveysSeenBy($this->tenant, $who($this->tenant)))->toEqualCanonicalizing($surveys);
    })->with([
        'the owner' => [fn (Tenant $tenant): User => ownerOf($tenant)],
        'a viewer with view-all-surveys' => [fn (Tenant $tenant): User => memberWith($tenant, TenantRole::Viewer, ['view-all-surveys'])],
    ]);

    it('shows nothing to whoever cannot view surveys, not even the ones they made', function (): void {
        $creator = memberOf($this->tenant, TenantRole::Viewer);
        $survey = accessSurvey($this->tenant, $creator);
        $role = resolve(CreateCompanyRole::class)->handle($this->tenant, 'Atiende quejas', ['handle-complaints'], null, ownerOf($this->tenant));
        resolve(PermissionRegistrar::class)->setPermissionsTeamId($this->tenant->id);
        $creator->syncRoles([$role]);
        workIn($this->tenant);

        expect(surveysSeenBy($this->tenant, $creator))->toBe([])
            ->and(resolve(SurveyAccess::class)->canSee($creator, $survey))->toBeFalse();
    });

    it('keeps a survey whose creator left for the owner, with no owner of its own', function (): void {
        $creator = memberOf($this->tenant, TenantRole::Hr);
        $survey = accessSurvey($this->tenant, $creator);

        $creator->delete();

        expect($survey->refresh()->owner_user_id)->toBeNull()
            ->and(surveysSeenBy($this->tenant, ownerOf($this->tenant)))->toBe([$survey->id]);
    });
});

describe('who manages a survey', function (): void {
    it('lets manage it whoever has manage-surveys and made it, has it shared or is the owner of the company', function (Closure $who, bool $manages): void {
        $survey = accessSurvey($this->tenant);
        $user = $who($this->tenant, $survey);
        workIn($this->tenant);

        expect(resolve(SurveyAccess::class)->canManage($user, $survey))->toBe($manages);
    })->with([
        'its creator' => [fn (Tenant $tenant, Survey $survey): User => User::query()->findOrFail($survey->owner_user_id), true],
        'hr with it shared' => [function (Tenant $tenant, Survey $survey): User {
            shareSurveyWith($survey, $hr = memberOf($tenant, TenantRole::Hr));

            return $hr;
        }, true],
        'the owner of the company' => [fn (Tenant $tenant): User => ownerOf($tenant), true],
        'hr without it shared' => [fn (Tenant $tenant): User => memberOf($tenant, TenantRole::Hr), false],
        'a viewer with it shared' => [function (Tenant $tenant, Survey $survey): User {
            shareSurveyWith($survey, $viewer = memberOf($tenant, TenantRole::Viewer));

            return $viewer;
        }, false],
        'hr with view-all-surveys, not shared' => [fn (Tenant $tenant): User => memberWith($tenant, TenantRole::Hr, ['view-all-surveys']), false],
        'its creator with manage-surveys but not view-surveys' => [function (Tenant $tenant, Survey $survey): User {
            $creator = memberHolding($tenant, ['manage-surveys']);
            $survey->update(['owner_user_id' => $creator->id]);

            return $creator;
        }, false],
    ]);

    it('answers 404 to hr on a survey of the company neither made nor shared with them', function (string $method, string $route, Closure $parameters, Closure $payload): void {
        $survey = accessSurvey($this->tenant);
        workIn($this->tenant);

        $this->actingAs(memberOf($this->tenant, TenantRole::Hr))
            ->{"{$method}Json"}(route($route, [$this->tenant, $survey, ...$parameters($survey)]), $payload($survey))
            ->assertNotFound();
        $this->actingAs(ownerOf($this->tenant))
            ->{"{$method}Json"}(route($route, [$this->tenant, $survey, ...$parameters($survey)]), $payload($survey))
            // A page or a count answers; a change goes back.
            ->assertStatus($method === 'get' ? 200 : 302);
    })->with(surveyWriteRoutes());

    it('answers 403 to whoever sees a survey but cannot manage it, before validating what they sent', function (string $method, string $route, Closure $parameters, Closure $who): void {
        $survey = accessSurvey($this->tenant);
        $user = $who($this->tenant, $survey);
        workIn($this->tenant);

        $this->actingAs($user)
            ->{"{$method}Json"}(route($route, [$this->tenant, $survey, ...$parameters($survey)]), [])
            ->assertForbidden()
            ->assertJsonMissingValidationErrors();
    })->with(array_map(fn (array $route): array => array_slice($route, 0, 3), surveyWriteRoutes()))->with([
        'a viewer with it shared' => [function (Tenant $tenant, Survey $survey): User {
            shareSurveyWith($survey, $viewer = memberOf($tenant, TenantRole::Viewer));

            return $viewer;
        }],
        'hr with view-all-surveys, not shared' => [fn (Tenant $tenant): User => memberWith($tenant, TenantRole::Hr, ['view-all-surveys'])],
    ]);

    it('lets hr with it shared and the owner of the company edit it', function (Closure $who): void {
        $survey = accessSurvey($this->tenant);
        $user = $who($this->tenant, $survey);
        workIn($this->tenant);

        $this->actingAs($user)
            ->putJson(route('tenant.surveys.builder.save', [$this->tenant, $survey, $survey->versions()->sole()]), ['definition' => validSurveyDefinition()])
            ->assertRedirect();
    })->with([
        'hr with it shared' => [function (Tenant $tenant, Survey $survey): User {
            shareSurveyWith($survey, $hr = memberOf($tenant, TenantRole::Hr));

            return $hr;
        }],
        'the owner of the company' => [fn (Tenant $tenant): User => ownerOf($tenant)],
    ]);

    it('answers 404 to the company A on every survey of B', function (string $method, string $route, Closure $parameters, Closure $payload): void {
        $b = surveysCompany();
        $survey = accessSurvey($b);
        workIn($b);
        $parameters = $parameters($survey);
        $payload = $payload($survey);

        $this->actingAs(ownerOf($this->tenant))
            ->{"{$method}Json"}(route($route, [$this->tenant, $survey, ...$parameters]), $payload)
            ->assertNotFound();
    })->with(surveyWriteRoutes());
});

describe('a list of surveys', function (): void {
    it('marks each survey seen with whether the person manages it, as canManage decides', function (Closure $who): void {
        $user = $who($this->tenant);
        $mine = accessSurvey($this->tenant, $user);
        $shared = accessSurvey($this->tenant);
        shareSurveyWith($shared, $user);
        accessSurvey($this->tenant);
        workIn($this->tenant);
        $access = resolve(SurveyAccess::class);

        $listed = $access->visibleWithManage($user)->get();

        expect($listed->pluck('id')->sort()->values()->all())->toBe($access->visible($user)->orderBy('id')->pluck('id')->sort()->values()->all())
            ->and($listed->mapWithKeys(fn (Survey $survey): array => [$survey->id => $survey->getAttribute('manageable')])->all())
            ->toBe($listed->mapWithKeys(fn (Survey $survey): array => [$survey->id => $access->canManage($user, $survey)])->all())
            ->and($listed->contains('id', $mine->id))->toBe($listed->contains('id', $shared->id));
    })->with([
        'hr' => [fn (Tenant $tenant): User => memberOf($tenant, TenantRole::Hr)],
        'the owner' => [fn (Tenant $tenant): User => ownerOf($tenant)],
        'a viewer with view-all-surveys' => [fn (Tenant $tenant): User => memberWith($tenant, TenantRole::Viewer, ['view-all-surveys'])],
        'hr with view-all-surveys' => [fn (Tenant $tenant): User => memberWith($tenant, TenantRole::Hr, ['view-all-surveys'])],
        'a viewer' => [fn (Tenant $tenant): User => memberOf($tenant, TenantRole::Viewer)],
    ]);

    it('lists nothing to whoever cannot view surveys', function (): void {
        $user = memberHolding($this->tenant, ['manage-surveys']);
        accessSurvey($this->tenant, $user);
        workIn($this->tenant);

        expect(resolve(SurveyAccess::class)->visibleWithManage($user)->get())->toBeEmpty();
    });
});

describe('sharing', function (): void {
    beforeEach(function (): void {
        $this->creator = memberOf($this->tenant, TenantRole::Hr);
        $this->survey = accessSurvey($this->tenant, $this->creator);
        $this->viewer = memberOf($this->tenant, TenantRole::Viewer);
        workIn($this->tenant);
    });

    it('shares the survey with a member who can view surveys, once, and writes it to the audit trail', function (): void {
        Log::spy();

        $this->actingAs($this->creator)->postJson(route('tenant.surveys.shares.store', [$this->tenant, $this->survey]), ['user_id' => $this->viewer->id])->assertRedirect();
        $this->actingAs($this->creator)->postJson(route('tenant.surveys.shares.store', [$this->tenant, $this->survey]), ['user_id' => $this->viewer->id])->assertRedirect();

        $entry = AuditEntry::query()->where('event', 'surveys.shared')->sole();
        expect($this->survey->shares()->pluck('user_id')->all())->toBe([$this->viewer->id])
            ->and($entry->subject_id)->toBe($this->survey->id)
            ->and($entry->actor_id)->toBe($this->creator->id)
            ->and($entry->metadata)->toBe(['user_id' => $this->viewer->id])
            ->and(resolve(SurveyAccess::class)->canSee($this->viewer, $this->survey))->toBeTrue();
        Log::shouldHaveReceived('info')->with('surveys.shared', ['survey_id' => $this->survey->id, 'member_user_id' => $this->viewer->id])->once();
    });

    it('does not share it with someone who cannot view surveys or is not of the company', function (Closure $who): void {
        $this->actingAs($this->creator)->postJson(route('tenant.surveys.shares.store', [$this->tenant, $this->survey]), ['user_id' => $who($this->tenant)])
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['user_id' => 'Solo puedes compartirla con alguien de la empresa que pueda ver encuestas.']);

        expect($this->survey->shares()->count())->toBe(0)
            ->and(AuditEntry::query()->where('event', 'surveys.shared')->count())->toBe(0);
    })->with([
        'a member without view-surveys' => [function (Tenant $tenant): int {
            $person = memberOf($tenant, TenantRole::Viewer);
            $role = resolve(CreateCompanyRole::class)->handle($tenant, 'Atiende quejas', ['handle-complaints'], null, ownerOf($tenant));
            resolve(PermissionRegistrar::class)->setPermissionsTeamId($tenant->id);
            $person->syncRoles([$role]);

            return $person->id;
        }],
        'a member of another company' => [fn (): int => memberOf(surveysCompany(), TenantRole::Hr)->id],
        'nobody' => [fn (): int => 424242],
    ]);

    it('refuses a share that names nobody', function (mixed $userId): void {
        $this->actingAs($this->creator)->postJson(route('tenant.surveys.shares.store', [$this->tenant, $this->survey]), ['user_id' => $userId])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('user_id');
    })->with(['missing' => [null], 'a text' => ['ana']]);

    it('stops sharing it, and writes it to the audit trail', function (): void {
        Log::spy();
        shareSurveyWith($this->survey, $this->viewer);

        $this->actingAs($this->creator)->deleteJson(route('tenant.surveys.shares.destroy', [$this->tenant, $this->survey, $this->viewer->id]))->assertRedirect();

        $entry = AuditEntry::query()->where('event', 'surveys.unshared')->sole();
        expect($this->survey->shares()->count())->toBe(0)
            ->and($entry->subject_id)->toBe($this->survey->id)
            ->and($entry->metadata)->toBe(['user_id' => $this->viewer->id])
            ->and(resolve(SurveyAccess::class)->canSee($this->viewer, $this->survey))->toBeFalse();
        Log::shouldHaveReceived('info')->with('surveys.unshared', ['survey_id' => $this->survey->id, 'member_user_id' => $this->viewer->id])->once();
    });

    it('shares it once when another request shares it with the same member at the same time', function (): void {
        // The other request writes its share right after this one looks for it and before this one writes. firstOrCreate
        // then falls back to createOrFirst, which takes the unique violation for the share already there.
        $raced = false;
        DB::listen(function (QueryExecuted $query) use (&$raced): void {
            if (! $raced && str_starts_with($query->sql, 'select') && str_contains($query->sql, 'from "survey_shares"')) {
                $raced = true;
                DB::table('survey_shares')->insert(['id' => (string) Str::uuid(), 'tenant_id' => $this->tenant->id, 'survey_id' => $this->survey->id, 'user_id' => $this->viewer->id]);
            }
        });

        resolve(ShareSurvey::class)->handle($this->survey, $this->viewer->id);
        resolve(ShareSurvey::class)->handle($this->survey, $this->viewer->id);

        expect($this->survey->shares()->pluck('user_id')->all())->toBe([$this->viewer->id])
            // The other request audits its own share; this one, having made none, adds nothing.
            ->and(AuditEntry::query()->where('event', 'surveys.shared')->count())->toBe(0);
    });

    it('neither shares nor stops sharing without its entry in the audit trail', function (): void {
        $other = memberOf($this->tenant, TenantRole::Viewer);
        shareSurveyWith($this->survey, $other);
        AuditEntry::creating(fn () => throw new RuntimeException('The audit trail is down.'));

        expect(fn () => resolve(ShareSurvey::class)->handle($this->survey, $this->viewer->id))->toThrow(RuntimeException::class)
            ->and(fn () => resolve(UnshareSurvey::class)->handle($this->survey, $other->id))->toThrow(RuntimeException::class)
            ->and($this->survey->shares()->pluck('user_id')->all())->toBe([$other->id]);
    });

    it('answers 404 to stop sharing with someone it is not shared with', function (): void {
        shareSurveyWith(accessSurvey($this->tenant, $this->creator), $this->viewer);

        $this->actingAs($this->creator)->deleteJson(route('tenant.surveys.shares.destroy', [$this->tenant, $this->survey, $this->viewer->id]))->assertNotFound();

        expect(AuditEntry::query()->where('event', 'surveys.unshared')->count())->toBe(0);
    });
});
