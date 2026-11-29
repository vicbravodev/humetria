<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Tenancy\Actions\GrantMemberPermissions;
use App\Modules\Tenancy\Contracts\CompanyAccess;
use App\Modules\Tenancy\Data\AreaAccess;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantType;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantMembership;
use App\Modules\Tenancy\Support\CompanyRoles;
use App\Modules\Tenancy\Support\PermissionCatalog;
use App\Modules\Tenancy\Support\RoutePermissions;
use Spatie\Permission\Models\Role;

const RECRUITMENT_PERMISSIONS = [
    'view-recruitment', 'manage-vacancies', 'review-candidates', 'approve-requisitions', 'approve-offers',
    'manage-recruitment-settings', 'manage-candidate-privacy',
];

/** @return list<string> what the template `$name` switches on */
function recruitmentTemplatePermissions(string $name): array
{
    return array_values(array_intersect(
        Role::query()->whereNull('tenant_id')->where('name', $name)->sole()->permissions->pluck('name')->all(),
        RECRUITMENT_PERMISSIONS,
    ));
}

it('the recruiter template has exactly these permissions', function (): void {
    $recruiter = Role::query()->whereNull('tenant_id')->where('name', 'recruiter')->sole();

    expect(TenantRole::Recruiter->value)->toBe('recruiter')
        ->and(TenantRole::Recruiter->label())->toBe('Reclutamiento')
        ->and(TenantRole::Recruiter->invitedAs('Acme'))->toBe('Te invitaron a reclutar en Acme')
        ->and($recruiter->guard_name)->toBe('web')
        ->and($recruiter->permissions->pluck('name')->all())->toEqualCanonicalizing(['view-recruitment', 'manage-vacancies', 'review-candidates', 'approve-requisitions', 'approve-offers', 'view-onboarding'])
        ->and(recruitmentTemplatePermissions('owner'))->toEqualCanonicalizing(RECRUITMENT_PERMISSIONS)
        ->and(recruitmentTemplatePermissions('hr'))->toEqualCanonicalizing(RECRUITMENT_PERMISSIONS)
        ->and(recruitmentTemplatePermissions('viewer'))->toBe(['view-recruitment'])
        ->and(recruitmentTemplatePermissions('committee'))->toBe([])
        ->and(recruitmentTemplatePermissions('complaints'))->toBe([])
        ->and(TenantType::Company->allows(TenantRole::Recruiter))->toBeTrue();
});

it('lists the seven recruitment permissions in the catalog, of the recruitment tool, with candidates and their privacy sensitive', function (): void {
    foreach (RECRUITMENT_PERMISSIONS as $name) {
        $permission = PermissionCatalog::find($name);

        expect($permission?->module)->toBe('recruitment')
            ->and($permission?->requiresModule?->value)->toBe('recruitment')
            ->and($permission?->sensitive)->toBe(in_array($name, ['review-candidates', 'manage-candidate-privacy'], true))
            ->and($permission?->unionAllowed)->toBeFalse();
    }
});

it('viewer can view but not manage', function (): void {
    $tenant = Tenant::factory()->create();
    $held = resolve(CompanyRoles::class)->effectivePermissions(memberOf($tenant, TenantRole::Viewer), $tenant);

    expect(array_values(array_intersect(array_keys($held), RECRUITMENT_PERMISSIONS)))->toBe(['view-recruitment']);
});

it('asks each recruitment route for its permission, the exact names before the catch-all', function (string $route, string $permission): void {
    expect(RoutePermissions::for($route))->toBe($permission);
})->with([
    ['tenant.recruitment.vacancies.index', 'view-recruitment'],
    ['tenant.recruitment.vacancies.show', 'view-recruitment'],
    ['tenant.recruitment.vacancies.ad', 'view-recruitment'],
    ['tenant.recruitment.metrics', 'view-recruitment'],
    ['tenant.recruitment.evidence', 'manage-vacancies'],
    ['tenant.recruitment.candidates.show', 'review-candidates'],
    ['tenant.recruitment.applications.move', 'review-candidates'],
    ['tenant.recruitment.applications.reject', 'review-candidates'],
    ['tenant.recruitment.applications.store', 'review-candidates'],
    ['tenant.recruitment.requisitions.decide', 'approve-requisitions'],
    ['tenant.recruitment.offers.approve', 'approve-offers'],
    ['tenant.recruitment.offers.index', 'view-recruitment'],
    ['tenant.recruitment.offers.revise', 'manage-vacancies'],
    ['tenant.recruitment.offers.send', 'manage-vacancies'],
    ['tenant.recruitment.offers.answer', 'manage-vacancies'],
    ['tenant.recruitment.offers.letter', 'manage-vacancies'],
    ['tenant.recruitment.settings.show', 'view-recruitment'],
    ['tenant.recruitment.settings.update', 'manage-recruitment-settings'],
    ['tenant.recruitment.privacy.export', 'manage-candidate-privacy'],
    ['tenant.recruitment.candidates.merge', 'manage-candidate-privacy'],
    ['tenant.recruitment.vacancies.store', 'manage-vacancies'],
    ['tenant.recruitment.requisitions.store', 'manage-vacancies'],
    ['tenant.recruitment.offers.store', 'manage-vacancies'],
    ['tenant.recruitment.hires.store', 'manage-vacancies'],
    ['tenant.recruitment.vacancies.kits.update', 'manage-vacancies'],
    ['tenant.recruitment.applications.interviews.store', 'review-candidates'],
    ['tenant.recruitment.applications.interviews.update', 'review-candidates'],
    ['tenant.recruitment.applications.scorecards.store', 'review-candidates'],
    ['tenant.recruitment.vacancies.ai.analysis', 'manage-vacancies'],
    ['tenant.recruitment.vacancies.ai.ad', 'manage-vacancies'],
    ['tenant.recruitment.vacancies.ai.questions', 'manage-vacancies'],
    ['tenant.recruitment.vacancies.ai.opportunities', 'manage-vacancies'],
    ['tenant.recruitment.applications.assess', 'review-candidates'],
]);

it('a union account cannot be granted recruitment permissions', function (): void {
    $company = Tenant::factory()->create();
    $inCompany = TenantMembership::query()->where('tenant_id', $company->id)->where('user_id', memberOf($company, TenantRole::Viewer)->id)->sole();
    $union = Tenant::factory()->union()->create();
    $person = memberOf($union, TenantRole::Hr);
    $inUnion = TenantMembership::query()->where('tenant_id', $union->id)->where('user_id', $person->id)->sole();
    $assignable = array_map(fn ($permission): string => $permission->name, PermissionCatalog::assignable($union));

    app(GrantMemberPermissions::class)->handle($inCompany, ['manage-vacancies'], ownerOf($company));

    expect(fn () => app(GrantMemberPermissions::class)->handle($inUnion, ['view-recruitment'], ownerOf($union)))->toThrow(InvalidArgumentException::class)
        ->and(resolve(CompanyRoles::class)->directPermissionsOf($person, $union))->toBe([])
        ->and(array_intersect($assignable, RECRUITMENT_PERMISSIONS))->toBe([])
        ->and(TenantType::Union->allows(TenantRole::Recruiter))->toBeFalse()
        ->and(resolve(CompanyRoles::class)->directPermissionsOf(User::query()->findOrFail($inCompany->user_id), $company))->toBe(['manage-vacancies']);
});

/*
 * The areas of «Roles y permisos» (PermissionAreas): one access level per tool plus its extras. Narrowing the list of vacancies
 * to the departments a recruiter works with belongs to the vacancy list (Task 8).
 */
it('gives a recruiter Reclutamiento at Administrar, Ingreso to look at, and nothing elsewhere', function (): void {
    $tenant = Tenant::factory()->create();
    $areas = fn (TenantRole $role): array => array_column(array_map(
        fn (AreaAccess $area): array => ['area' => $area->area, 'level' => $area->level, 'extras' => $area->extras],
        resolve(CompanyAccess::class)->areasOf($tenant->id, memberOf($tenant, $role)->id),
    ), null, 'area');

    $recruiter = $areas(TenantRole::Recruiter);
    $elsewhere = array_diff_key($recruiter, ['Reclutamiento' => true, 'Ingreso' => true]);

    expect($recruiter['Reclutamiento'])->toBe(['area' => 'Reclutamiento', 'level' => 'Administrar', 'extras' => ['revisa candidatos', 'aprueba requisiciones', 'aprueba ofertas']])
        ->and($recruiter['Ingreso'])->toBe(['area' => 'Ingreso', 'level' => 'Ver', 'extras' => []])
        ->and(array_unique(array_column($elsewhere, 'level')))->toBe(['Sin acceso'])
        ->and(array_merge(...array_column($elsewhere, 'extras')))->toBe([])
        ->and($areas(TenantRole::Viewer)['Reclutamiento'])->toBe(['area' => 'Reclutamiento', 'level' => 'Ver', 'extras' => []])
        ->and($areas(TenantRole::Hr)['Reclutamiento']['extras'])->toBe(['revisa candidatos', 'aprueba requisiciones', 'aprueba ofertas', 'configura reclutamiento', 'atiende la privacidad de candidatos']);
});
