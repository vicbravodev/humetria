<?php

declare(strict_types=1);

use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Http\Controllers\ToolSettingsController;
use App\Modules\Tenancy\Http\Requests\ToolSettingsRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Support\RoutePermissions;
use App\Modules\Tenancy\Support\ToolSettings;
use Carbon\CarbonImmutable;
use Inertia\Testing\AssertableInertia as Assert;

mutates(ToolSettingsController::class, ToolSettingsRequest::class, ToolSettings::class);

beforeEach(function (): void {
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
});

it('lives at /admin/{company}/settings/tools/{tool}', function (): void {
    expect(route('tenant.tool-settings.show', ['acme', 'vacations'], false))->toBe('/admin/acme/settings/tools/vacations');
});

it('sends guests to the login', function (): void {
    $this->get(route('tenant.tool-settings.show', ['acme', 'vacations']))->assertRedirect(route('company.login', 'acme'));
});

it('opens the settings of a tool to whoever sees one of its settings in the menu, naming the tool', function (string $tool, string $permission): void {
    $this->actingAs(memberHolding($this->tenant, [$permission]))
        ->get(route('tenant.tool-settings.show', ['acme', $tool]))
        ->assertOk()
        ->assertInertia(fn (Assert $page) => $page->component('tenancy/tool-settings')->where('tool', $tool));
})->with([
    'the policies of the vacations, read' => ['vacations', 'view-vacations'],
    'their configuration' => ['vacations', 'manage-vacations'],
    'the policy of attendance, read' => ['attendance', 'view-attendance'],
    'the setup of attendance' => ['attendance', 'manage-attendance'],
    'Gastos' => ['expenses', 'manage-expenses'],
    'the policy of NOM-035, read' => ['nom035', 'view-disclosure'],
    'NOM-037' => ['nom037', 'manage-telework'],
    'the channel of complaints' => ['complaints', 'manage-complaint-channel'],
    'the settings of recruitment, read' => ['recruitment', 'view-recruitment'],
    'the privacy of candidates' => ['recruitment', 'manage-candidate-privacy'],
    'the catalog of onboarding, read' => ['onboarding', 'view-onboarding'],
]);

it('answers 403 to whoever sees none of the settings of that tool', function (): void {
    $this->actingAs(memberHolding($this->tenant, ['view-vacations', 'view-expenses']))
        ->get(route('tenant.tool-settings.show', ['acme', 'expenses']))
        ->assertForbidden();
});

it('answers 404 to a tool that does not exist, or that is no tool with settings', function (string $tool): void {
    $this->actingAs(ownerOf($this->tenant))
        ->get("/admin/acme/settings/tools/{$tool}")
        ->assertNotFound();
})->with(['payroll', 'climate', 'nom_035', 'vacations/policies']);

it('answers 404 to a tool the company does not have', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['attendance'], CarbonImmutable::now(config()->string('app.display_timezone')));

    $owner = ownerOf($this->tenant);

    $this->actingAs($owner)
        ->get(route('tenant.tool-settings.show', ['acme', 'vacations']))
        ->assertNotFound();
    $this->actingAs($owner)
        ->get(route('tenant.tool-settings.show', ['acme', 'attendance']))
        ->assertOk();
});

it('answers 404 with the address of another company', function (): void {
    Tenant::factory()->create(['slug' => 'otra']);

    $this->actingAs(ownerOf($this->tenant))
        ->get(route('tenant.tool-settings.show', ['otra', 'vacations']))
        ->assertNotFound();
});

it('asks the route for every permission any tool opens it with, and nothing else', function (): void {
    expect(RoutePermissions::anyOf('tenant.tool-settings.show'))
        ->toEqualCanonicalizing(array_values(array_unique(array_merge(...array_values(ToolSettings::PERMISSIONS)))));
});

it('sends no answer of anyone: only the tool', function (): void {
    $this->actingAs(ownerOf($this->tenant))
        ->get(route('tenant.tool-settings.show', ['acme', 'complaints']))
        ->assertInertia(fn (Assert $page) => $page->component('tenancy/tool-settings')
            ->missing('answers')
            ->missing('responses')
            ->where('tool', 'complaints'));
});
