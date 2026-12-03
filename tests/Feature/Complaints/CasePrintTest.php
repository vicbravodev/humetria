<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Complaints\Actions\RecordCaseExport;
use App\Modules\Complaints\Enums\RespondentKind;
use App\Modules\Complaints\Models\Complaint;
use App\Modules\Complaints\Models\ComplaintAssignment;
use App\Modules\Complaints\Models\ComplaintChannel;
use App\Modules\Complaints\Models\ComplaintEntry;
use App\Modules\Complaints\Models\ComplaintHandler;
use App\Modules\Tenancy\Data\BrandPalette;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Log;

mutates(RecordCaseExport::class);

beforeEach(function (): void {
    Carbon::setTestNow('2026-11-20 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme', 'trade_name' => 'Acme Industrial']);
    $this->owner = memberOf($this->tenant, TenantRole::Owner);
    $this->channel = ComplaintChannel::factory()->forTenant($this->tenant->id)->active()->create();
    ComplaintHandler::factory()->company($this->tenant->id)->create(['user_id' => $this->owner->id]);
    $this->complaint = Complaint::factory()->create(['tenant_id' => $this->tenant->id, 'channel_id' => $this->channel->id, 'respondent_kind' => RespondentKind::Coworker, 'received_on' => '2026-11-18', 'description' => 'Me gritan en cada turno']);
    ComplaintAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'complaint_id' => $this->complaint->id, 'user_id' => $this->owner->id]);
    workIn($this->tenant);
});

function casePrintUrl(object $test): string
{
    return route('tenant.complaints.cases.print', [$test->tenant, $test->complaint->id]);
}

it('prints the whole case, past the page of twenty the screen shows, oldest first', function (): void {
    foreach (range(1, 25) as $position) {
        ComplaintEntry::factory()->fromReporter('2026-11-19')->create(['tenant_id' => $this->tenant->id, 'complaint_id' => $this->complaint->id, 'position' => $position, 'body' => sprintf('Mensaje número %02d.', $position)]);
    }

    $this->actingAs($this->owner)->get(casePrintUrl($this))->assertOk()
        ->assertViewIs('complaints.case-print')
        ->assertSeeInOrder([$this->complaint->reference, 'Me gritan en cada turno', 'Mensaje número 01.', 'Mensaje número 21.', 'Mensaje número 25.', 'Se recibió en el canal y se asignó.'])
        ->assertSee($this->owner->name)
        ->assertSee('Información confidencial')
        ->assertDontSee('style="', false);
});

it('records that the case was printed, with a folio taken from that record and no word of the case', function (): void {
    Log::spy();

    $response = $this->actingAs($this->owner)->get(casePrintUrl($this))->assertOk();

    $entry = AuditEntry::query()->where('event', 'complaint.exported')->sole();
    expect($entry->subject_id)->toBe($this->complaint->id)->and(json_encode($entry->metadata))->not->toContain('gritan');
    $response->assertSee('QUE-2026-'.strtoupper(substr(str_replace('-', '', $entry->id), -8)));
    Log::shouldHaveReceived('info')->with('complaints.case_exported', ['complaint_id' => $this->complaint->id])->once();
});

it('carries no name nor contact on the sheet of an anonymous case', function (): void {
    $this->actingAs($this->owner)->get(casePrintUrl($this))->assertSee('Anónima: no se sabe quién es.')->assertDontSee('Confidencial:');
});

it('answers 404 to whoever does not have the case, and 403 to a viewer, recording nothing', function (): void {
    $stranger = memberOf($this->tenant, TenantRole::Hr);

    $this->actingAs($stranger)->get(casePrintUrl($this))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(casePrintUrl($this))->assertForbidden();
    expect(AuditEntry::query()->where('event', 'complaint.exported')->count())->toBe(0);
});

it('answers 404 to a case of another company', function (): void {
    $other = Tenant::factory()->create(['slug' => 'otra']);
    $foreign = Complaint::factory()->create(['tenant_id' => $other->id]);

    $this->actingAs($this->owner)->get(route('tenant.complaints.cases.print', [$this->tenant, $foreign->id]))->assertNotFound();
});

it('wears the logo and accent of the company, with the Humetría seal, and keeps a hostile name inside the sheet', function (): void {
    $this->tenant->update(['logo_path' => 'logos/x/a.png', 'logo_width' => 100, 'logo_height' => 40, 'brand_color' => '#6a1b9a', 'trade_name' => 'La "Mejor" </style> SA']);

    $html = (string) $this->actingAs($this->owner)->get(casePrintUrl($this))->assertOk()->getContent();

    expect($html)->toMatch('/<img class="logo" src="[^"]*logos\/x\/a\.png"/')
        ->toContain(':root{--primary:'.BrandPalette::from('#6a1b9a')->light.';')
        ->toContain('Hecho con Humetría')
        ->not->toContain('</style> SA');
});
