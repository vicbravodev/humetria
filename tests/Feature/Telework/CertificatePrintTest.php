<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Telework\Models\TeleworkProfile;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

// The printed certificate that NOM-037 does not apply to a center: one formal sheet with its folio, what was declared, when and
// by whom, and the line for the signature of who declares. It names who declared, never who printed it.

beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Servicios SA de CV']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $this->author = User::factory()->create(['name' => 'Rita Ramírez']);
    $this->url = route('tenant.telework.certificate.print', [$this->tenant, $this->center->id]);
});

it('prints the certificate whole, with the day, the center, who declared it and the line to sign', function (): void {
    TeleworkProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'declared_by' => $this->author->id, 'declared_on' => '2026-02-03']);
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $viewer->update(['name' => 'Quien Imprime']);

    $this->actingAs($viewer)->get($this->url)->assertOk()
        ->assertViewIs('telework.certificate-print')
        ->assertSeeInOrder(['Constancia de que la norma no aplica', 'NOM-037-STPS-2023 · Teletrabajo', 'Acme Servicios SA de CV', 'Oficinas Monterrey', '3 de febrero de 2026', 'Rita Ramírez', '330-A', 'Esta constancia guarda la declaración tal como se hizo, con su fecha.', 'Nombre y firma de quien declara'])
        ->assertSee('Se declaró que en este centro de trabajo nadie labora fuera de sus instalaciones más del 40 % de su tiempo. Por eso no tiene personas en teletrabajo en los términos del artículo 330-A de la Ley Federal del Trabajo, y la NOM-037-STPS-2023 no le aplica mientras eso no cambie.')
        ->assertDontSee('Quien Imprime')
        ->assertDontSee('style="', false);
});

it('records the printing, with a folio taken from that record', function (): void {
    TeleworkProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'declared_by' => $this->author->id]);
    Log::spy();

    $response = $this->actingAs($hr = memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'telework.certificate_printed')->sole();
    expect($entry->actor_id)->toBe($hr->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id]);
    $response->assertSee('N037-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('telework.certificate_printed', ['work_center_id' => $this->center->id])->once();
});

it('has no printed certificate where the screen has none, for a center the Comisión does not sit on, or without the permission', function (): void {
    $this->actingAs(ownerOf($this->tenant))->get($this->url)->assertNotFound();
    TeleworkProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    $other = WorkCenter::factory()->for($this->tenant)->create();
    $member = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $other->id, 'user_id' => $member->id]);

    $this->actingAs($member)->get($this->url)->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'telework.certificate_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document', function (): void {
    TeleworkProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.telework.certificate', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
