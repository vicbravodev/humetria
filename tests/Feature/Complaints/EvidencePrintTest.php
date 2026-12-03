<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Complaints\Models\ComplaintHandler;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Inertia\Testing\AssertableInertia as Assert;

mutates(App\Modules\Complaints\Actions\RecordEvidenceExport::class);

// The printed evidence of the mechanism (NOM-035 8.1 b, 10.2): a sheet of its own with how the channel is set up, its whole
// procedure, who attends it and its numbers with the minimum per group. Never a case, never a person, not even who printed it.

beforeEach(function (): void {
    $this->travelTo('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial', 'min_group' => 5]);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    $this->procedure = implode("\n", array_map(fn (int $index): string => "Paso {$index} del procedimiento.", range(1, 40)));
    $this->channel = ComplaintChannel::factory()->forTenant($this->tenant->id)->active()->create(['published_on' => '2026-02-01', 'procedure' => $this->procedure, 'acknowledge_within_days' => 3, 'resolve_within_days' => 30, 'retention_months' => 36]);
    workIn($this->tenant);
    $this->url = route('tenant.complaints.evidence.print', $this->tenant);
});

it('prints the mechanism, its whole procedure, who attends it and its numbers', function (): void {
    ComplaintHandler::factory()->company($this->tenant->id)->create(['user_id' => $this->owner->id]);
    Complaint::factory()->count(6)->create(['tenant_id' => $this->tenant->id, 'channel_id' => $this->channel->id]);

    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertViewIs('complaints.evidence-print')
        ->assertSeeInOrder(['Mecanismo seguro y confidencial para quejas y denuncias', 'NOM-035-STPS-2018, numerales 8.1 b y 10.2', 'Dirección del canal', $this->channel->publicUrl(), 'Dentro de 3 días (plazo que se fija la empresa)', '36 meses después del cierre', 'Procedimiento por escrito', 'Paso 1 del procedimiento.', 'Paso 40 del procedimiento.', 'Quién lo atiende', '1 persona designada', 'Casos recibidos: 6', 'Por tipo', 'Por estatus'])
        ->assertSee('Una cifra menor a 5 no se muestra, y a veces tampoco la de al lado, para que no se pueda deducir quién usó el canal. Los casos que ya se purgaron cuentan.')
        ->assertDontSee('<a ', false)
        ->assertDontSee('style="', false);
});

it('names no person and carries nothing of a case', function (): void {
    $this->owner->update(['name' => 'Quien Imprime']);
    ComplaintHandler::factory()->company($this->tenant->id)->create(['user_id' => $this->owner->id]);
    Complaint::factory()->create(['tenant_id' => $this->tenant->id, 'channel_id' => $this->channel->id, 'description' => 'Una historia reservada', 'reference' => 'SECRET12', 'reporter_name' => 'Rosa Aguilar', 'identity_mode' => 'confidential']);

    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertSee('menos de 5')
        ->assertDontSee('Quien Imprime')->assertDontSee('reservada')->assertDontSee('SECRET12')->assertDontSee('Rosa');
});

it('says on paper, without addressing anyone, that the company set no minimum', function (): void {
    $this->tenant->update(['min_group' => 1]);

    $this->actingAs($this->owner)->get($this->url)->assertOk()
        ->assertSee('La empresa no fijó un mínimo de personas por grupo: el resultado de un grupo muy pequeño podría permitir identificar respuestas.')
        ->assertDontSee('Tu empresa');
});

it('takes its folio from the record of the printing', function (): void {
    $response = $this->actingAs($this->owner)->get($this->url)->assertOk();

    $entry = AuditEntry::query()->where('event', 'complaint_channel.evidence_exported')->sole();
    $response->assertSee('QUE-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
});

it('gives the screen the address of its printed document', function (): void {
    $this->actingAs($this->owner)->get(route('tenant.complaints.evidence', $this->tenant))
        ->assertInertia(fn (Assert $page) => $page->where('printUrl', $this->url));
});
