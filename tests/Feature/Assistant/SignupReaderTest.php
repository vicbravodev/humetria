<?php

declare(strict_types=1);

use App\Modules\Assistant\Support\Readers\SignupReader;
use App\Modules\Assistant\Tools\GetComplianceOverview;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\CompanySignupInbox;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;

mutates(SignupReader::class, CompanySignupInbox::class);

// Humi tells whoever manages the organization how the requests by link stand: by their counts, never who. The line is told
// only while a link takes requests or something waits for review; a company that never used them does not hear of it.

beforeEach(function (): void {
    $this->a = Tenant::factory()->create(['slug' => 'aceros']);
    $this->center = WorkCenter::factory()->for($this->a)->create();
});

function signupLinkIn(Tenant $tenant, WorkCenter $center, array $state = []): SignupLink
{
    return SignupLink::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, ...$state]);
}

/** The line of Solicitudes de alta in the overview of `$scope`, or null when Humi does not tell it. */
function signupLine(object $scope): ?array
{
    return array_values(array_filter(toolCard(GetComplianceOverview::class, $scope)['rows'], fn (array $row): bool => $row['key'] === 'signup_requests'))[0] ?? null;
}

it('is pending while requests wait for review, by their count and never who', function (): void {
    $link = signupLinkIn($this->a, $this->center);
    SignupRequest::factory()->count(2)->create(['tenant_id' => $this->a->id, 'signup_link_id' => $link->id, 'name' => 'Rosa Aguilar']);
    SignupRequest::factory()->create(['tenant_id' => $this->a->id, 'signup_link_id' => $link->id, 'duplicate_match' => SignupMatch::Repeated]);
    SignupRequest::factory()->approved()->create(['tenant_id' => $this->a->id, 'signup_link_id' => $link->id]);

    $line = signupLine(assistantScopeIn($this->a));

    expect($line)->toBe([
        'key' => 'signup_requests', 'label' => 'Solicitudes de alta', 'state' => 'pending', 'stateLabel' => 'Pendiente',
        'summary' => 'Tienes 2 solicitudes de alta por revisar. 1 enlace recibe registros.',
        'link' => '/admin/aceros/employees/signup-requests',
    ])->and(json_encode($line))->not->toContain('Rosa');
});

it('is up to date while links take requests and nothing waits', function (): void {
    signupLinkIn($this->a, $this->center);
    signupLinkIn($this->a, WorkCenter::factory()->for($this->a)->create());

    expect(signupLine(assistantScopeIn($this->a)))->toMatchArray([
        'state' => 'up_to_date', 'stateLabel' => 'Al día',
        'summary' => 'No hay solicitudes de alta por revisar. 2 enlaces reciben registros.',
        'link' => '/admin/aceros/employees/signup-links',
    ]);
});

it('says when requests wait though no link takes more', function (): void {
    $link = signupLinkIn($this->a, $this->center, ['status' => SignupLinkStatus::Paused]);
    SignupRequest::factory()->create(['tenant_id' => $this->a->id, 'signup_link_id' => $link->id]);

    expect(signupLine(assistantScopeIn($this->a)))->toMatchArray([
        'state' => 'pending',
        'summary' => 'Tienes 1 solicitud de alta por revisar. Ningún enlace recibe registros ahora.',
    ]);
});

it('is not told to a company without a link that takes requests nor anything to review', function (): void {
    signupLinkIn($this->a, $this->center, ['status' => SignupLinkStatus::Paused]);
    signupLinkIn($this->a, WorkCenter::factory()->for($this->a)->create(), ['expires_at' => now()->subMinute()]);

    expect(signupLine(assistantScopeIn($this->a)))->toBeNull();
});

it('is not told to whoever does not manage the organization', function (): void {
    $link = signupLinkIn($this->a, $this->center);
    SignupRequest::factory()->create(['tenant_id' => $this->a->id, 'signup_link_id' => $link->id]);

    expect(signupLine(assistantScopeIn($this->a, TenantRole::Viewer)))->toBeNull();
});

it('counts only the current company', function (): void {
    $other = Tenant::factory()->create();
    $link = signupLinkIn($other, WorkCenter::factory()->for($other)->create());
    SignupRequest::factory()->create(['tenant_id' => $other->id, 'signup_link_id' => $link->id]);

    expect(signupLine(assistantScopeIn($this->a)))->toBeNull();
});
