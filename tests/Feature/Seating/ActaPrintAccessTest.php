<?php

declare(strict_types=1);

use App\Modules\Seating\Actions\DeclareProfile;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\AssessmentSignableSource;
use App\Modules\Seating\Support\CenterAccess;
use App\Modules\Seating\Support\CertificateSignableSource;
use App\Modules\Seating\Support\RisksSignableSource;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;

mutates(AssessmentSignableSource::class, RisksSignableSource::class, CertificateSignableSource::class, CenterAccess::class);

/*
 * An acta of Ley Silla printed by someone other than its signer (spec «Firma por documento» §7) follows the module's own
 * pages: the Comisión only sees the centers it sits on, so an acta of another center is a 404 for it, as that center's pages
 * are; RH and the owner see every center.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->north = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->south = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Sur']);
    $this->cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id, 'user_id' => $this->cora->id]);
    $this->sara = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->south->id, 'user_id' => $this->sara->id]);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->owner = ownerOf($this->tenant);

    $position = StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id]);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->north->id]);
    $assessment = RiskAssessment::factory()->signed()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $this->north->id]);
    $profile = resolve(DeclareProfile::class)->handle($this->south->id, null, true, null, $this->hr->id);

    $this->actas = [
        'the assessment' => Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => 'seating.assessment', 'reference' => $assessment->id, 'signer_user_id' => memberOf($this->tenant, TenantRole::Committee)->id]),
        'the risks' => Signature::factory()->create(['tenant_id' => $this->tenant->id, 'kind' => 'seating.risks', 'reference' => $assessment->id, 'signer_employee_id' => $ana->id]),
        'the certificate' => Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => 'seating.certificate', 'reference' => $profile->id, 'signer_user_id' => memberOf($this->tenant, TenantRole::Hr)->id]),
    ];
    // The member who sits on the acta's center, and the one who does not.
    $this->members = [
        'the assessment' => [$this->cora, $this->sara],
        'the risks' => [$this->cora, $this->sara],
        'the certificate' => [$this->sara, $this->cora],
    ];
});

it('refuses the acta to a member of the Comisión of another center, as that center\'s pages do', function (string $acta): void {
    [, $outsider] = $this->members[$acta];

    $this->actingAs($outsider)->get(route('tenant.signatures.print', ['acme', $this->actas[$acta]->id]))->assertNotFound();
})->with(['the assessment', 'the risks', 'the certificate']);

it('prints the acta to a member of the Comisión of its center, to RH and to the owner', function (string $acta): void {
    [$member] = $this->members[$acta];

    foreach ([$member, $this->hr, $this->owner] as $account) {
        $this->actingAs($account)->get(route('tenant.signatures.print', ['acme', $this->actas[$acta]->id]))->assertOk()->assertSee('Acta de firma');
    }
})->with(['the assessment', 'the risks', 'the certificate']);

it('refuses an acta whose record is not of the module, or whose center was archived', function (): void {
    $stray = Signature::factory()->account()->create(['tenant_id' => $this->tenant->id, 'kind' => 'seating.assessment', 'reference' => '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b']);
    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $stray->id]))->assertNotFound();

    $this->north->forceFill(['archived_at' => now()])->save();

    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $this->actas['the assessment']->id]))->assertNotFound();
    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $this->actas['the risks']->id]))->assertNotFound();
});
