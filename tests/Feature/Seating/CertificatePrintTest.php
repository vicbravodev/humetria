<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Models\User;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;

// The printed certificate that Ley Silla does not apply to a center: one formal sheet with its folio, what was declared, when
// and by whom, and the line for the signature of who declares. It names who declared, never who printed it.

beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'legal_name' => 'Acme Servicios SA de CV']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Oficinas Monterrey']);
    $this->author = User::factory()->create(['name' => 'Rita Ramírez']);
    $this->where = ['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id];
    $this->url = route('tenant.seating.certificate.print', [$this->tenant, $this->center->id]);
});

it('prints the certificate whole, with the day, the center, who declared it and the line to sign', function (): void {
    SeatingProfile::factory()->create($this->where + ['sector' => null, 'no_standing_positions' => true, 'declared_by' => $this->author->id, 'declared_on' => '2026-02-03']);
    $viewer = memberOf($this->tenant, TenantRole::Viewer);
    $viewer->update(['name' => 'Quien Imprime']);

    $this->actingAs($viewer)->get($this->url)->assertOk()
        ->assertViewIs('seating.certificate-print')
        ->assertSeeInOrder(['Constancia de que la norma no aplica', 'Ley Silla · trabajo de pie', 'Acme Servicios SA de CV', 'Oficinas Monterrey', '3 de febrero de 2026', 'Rita Ramírez', 'artículo 132', 'Esta constancia guarda la declaración tal como se hizo, con su fecha.', 'Nombre y firma de quien declara'])
        ->assertSee('Se declaró que en este centro de trabajo nadie hace su trabajo de pie durante su jornada laboral. Por eso no tiene puestos que requieran los asientos que pide el artículo 132, fracción V, de la Ley Federal del Trabajo mientras eso no cambie.')
        ->assertDontSee('Quien Imprime')
        ->assertDontSee('Representante de la empresa')
        ->assertDontSee('style="', false);
});

it('records the printing, with a folio taken from that record', function (): void {
    SeatingProfile::factory()->create($this->where + ['no_standing_positions' => true, 'declared_by' => $this->author->id]);
    Log::spy();

    $response = $this->actingAs($hr = memberOf($this->tenant, TenantRole::Hr))->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'seating.certificate_printed')->sole();
    expect($entry->actor_id)->toBe($hr->id)->and($entry->metadata)->toEqual(['work_center_id' => $this->center->id]);
    $response->assertSee('SIL-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('seating.certificate_printed', ['work_center_id' => $this->center->id])->once();
});

it('has no printed certificate where the screen has none, for another company or without the permission', function (): void {
    SeatingProfile::factory()->create($this->where + ['no_standing_positions' => true]);
    StandingPosition::factory()->create($this->where);
    $theirs = SeatingProfile::factory()->create(['no_standing_positions' => true]);

    $this->actingAs(ownerOf($this->tenant))->get($this->url)->assertNotFound();
    $this->get(route('tenant.seating.certificate.print', [$this->tenant, $theirs->work_center_id]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Accounting))->get($this->url)->assertForbidden();
    expect(AuditEntry::query()->where('event', 'seating.certificate_printed')->count())->toBe(0);
});

it('gives the screen the address of its printed document', function (): void {
    SeatingProfile::factory()->create($this->where + ['no_standing_positions' => true]);

    $this->actingAs(ownerOf($this->tenant))->get(route('tenant.seating.certificate', [$this->tenant, $this->center->id]))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
