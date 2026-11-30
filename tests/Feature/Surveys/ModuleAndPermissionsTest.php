<?php

declare(strict_types=1);

use App\Modules\Tenancy\Actions\GrantModule;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\Module;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\PermissionCatalog;
use App\Modules\Tenancy\Support\PlanPage;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Inertia\Testing\AssertableInertia as Assert;

mutates(PlanPage::class);

/** @return list<string> the template roles that hold `$permission` */
function surveysRolesWith(string $permission): array
{
    return DB::table('roles')
        ->join('role_has_permissions', 'roles.id', '=', 'role_has_permissions.role_id')
        ->join('permissions', 'permissions.id', '=', 'role_has_permissions.permission_id')
        ->where('permissions.name', $permission)->whereNull('roles.tenant_id')->pluck('roles.name')->all();
}

it('is a company module that no plan of any version includes', function (): void {
    $included = [];

    foreach (config()->array('billing.versions') as $version) {
        foreach ($version['plans'] as $plan) {
            $included = [...$included, ...$plan['modules']];
        }
    }

    expect(Module::CustomSurveys->value)->toBe('custom_surveys')
        ->and(Module::CustomSurveys->label())->toBe('Encuestas')
        ->and($included)->not->toBeEmpty()->not->toContain('custom_surveys');
});

it('is not kept by a company that no plan has spoken for: it is only granted', function (): void {
    expect(Module::CustomSurveys->keptWithoutPlan())->toBeFalse()
        ->and(resolve(CompanyModules::class)->enabled(Tenant::factory()->create()->id, 'custom_surveys'))->toBeFalse();
});

it('is not listed on the plan page while it is off, and is once it is granted', function (): void {
    $tenant = Tenant::factory()->create();
    resolve(CompanyModules::class)->syncPlan($tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));
    $this->actingAs(ownerOf($tenant));

    $this->get(route('tenant.plan', $tenant))->assertInertia(fn (Assert $page) => $page
        ->where('tools', fn ($tools): bool => collect($tools)->firstWhere('label', 'Encuestas') === null));

    resolve(GrantModule::class)->handle($tenant, 'custom_surveys', 'Piloto de encuestas', null, superadmin());

    $this->get(route('tenant.plan', $tenant))->assertInertia(fn (Assert $page) => $page
        ->where('tools', fn ($tools): bool => collect($tools)->firstWhere('label', 'Encuestas')['active'] === true));
});

it('hands the survey permissions to the roles of the spec, and seeing every survey only to the owner', function (): void {
    expect(surveysRolesWith('view-surveys'))->toEqualCanonicalizing(['owner', 'hr', 'viewer'])
        ->and(surveysRolesWith('manage-surveys'))->toEqualCanonicalizing(['owner', 'hr'])
        ->and(surveysRolesWith('view-all-surveys'))->toBe(['owner']);
});

it('tells the panel who may see, manage and see every survey', function (TenantRole $role, bool $view, bool $manage, bool $all): void {
    $tenant = Tenant::factory()->create();

    $this->actingAs(memberOf($tenant, $role))->get(route('tenant.dashboard', $tenant))
        ->assertInertia(fn (Assert $page) => $page
            ->where('tenant.can.view_surveys', $view)
            ->where('tenant.can.manage_surveys', $manage)
            ->where('tenant.can.view_all_surveys', $all));
})->with([
    'owner' => [TenantRole::Owner, true, true, true],
    'hr' => [TenantRole::Hr, true, true, false],
    'viewer' => [TenantRole::Viewer, true, false, false],
]);

it('gives the Comisión and the handler of complaints no survey permission', function (TenantRole $role): void {
    $tenant = Tenant::factory()->create();
    $this->actingAs(memberOf($tenant, $role));
    workIn($tenant);

    expect(Gate::any(['view-surveys', 'manage-surveys', 'view-all-surveys']))->toBeFalse();
})->with([TenantRole::Committee, TenantRole::Complaints]);

it('ties the three permissions to the module and marks seeing every survey as sensitive', function (): void {
    $permissions = array_map(fn (string $name) => PermissionCatalog::find($name) ?? throw new RuntimeException("missing {$name}"), ['view-surveys', 'manage-surveys', 'view-all-surveys']);

    expect(array_map(fn ($permission) => $permission->requiresModule, $permissions))->toBe([Module::CustomSurveys, Module::CustomSurveys, Module::CustomSurveys])
        ->and(array_map(fn ($permission): bool => $permission->sensitive, $permissions))->toBe([false, false, true])
        ->and(array_map(fn ($permission): bool => $permission->ownerOnly, $permissions))->toBe([false, false, false]);
});

/**
 * config/surveys.php read with `$env` set where env() looks: $_SERVER first (the .env of CI, copied from .env.example, puts
 * the keys there), then $_ENV and getenv. Each place gets its value back afterwards.
 *
 * @param  array<string, string>  $env
 * @return array<string, mixed>
 */
function surveysConfigWith(array $env): array
{
    $before = [];

    foreach ($env as $key => $value) {
        $before[$key] = [$_SERVER[$key] ?? null, $_ENV[$key] ?? null, getenv($key)];
        $_SERVER[$key] = $_ENV[$key] = $value;
        putenv("{$key}={$value}");
    }

    try {
        return require base_path('config/surveys.php');
    } finally {
        foreach ($before as $key => [$server, $environment, $process]) {
            if ($server === null) {
                unset($_SERVER[$key]);
            } else {
                $_SERVER[$key] = $server;
            }

            if ($environment === null) {
                unset($_ENV[$key]);
            } else {
                $_ENV[$key] = $environment;
            }

            putenv($process === false ? $key : "{$key}={$process}");
        }
    }
}

it('keeps the comment and recommendation minimums from being lowered by the environment', function (): void {
    $config = require base_path('config/surveys.php');
    $lowered = surveysConfigWith(['SURVEYS_MIN_COMMENTS' => '3', 'SURVEYS_MIN_RECOMMEND' => '5']);
    $raised = surveysConfigWith(['SURVEYS_MIN_COMMENTS' => '12']);

    expect($config)->toBe(['min_comments' => 10, 'min_recommend' => 30, 'kiosk_reset_seconds' => 5])
        ->and(config('surveys.min_comments'))->toBe(10)
        ->and(config('surveys.min_recommend'))->toBe(30)
        ->and(config('surveys.kiosk_reset_seconds'))->toBe(5)
        ->and($lowered['min_comments'])->toBe(10)
        ->and($lowered['min_recommend'])->toBe(30)
        ->and($raised['min_comments'])->toBe(12)
        ->and(file_get_contents(base_path('.env.example')))->toContain('SURVEYS_MIN_COMMENTS=10')->toContain('SURVEYS_MIN_RECOMMEND=30');
});
