<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Log\Events\MessageLogged;
use Illuminate\Support\Facades\Log;
use Tests\Support\PanelSigning;

/*
 * Signing the assessment with the account's key and the person's acknowledgment of the risks (spec «Firma por documento» §7)
 * write the acta's id to the logs and the audit trail, never the scores, the notes, the level or the acta's text (C-18).
 */
it('signs the assessment with the key and acknowledges the risks without writing scores, notes or the acta text to logs or audit', function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($tenant);
    $center = WorkCenter::factory()->for($tenant)->create();
    $position = StandingPosition::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id]);
    $ana = EmployeeFactory::new()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'name' => 'Ana Ruiz']);
    PositionAssignment::factory()->create(['tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'position_id' => $position->id]);
    $cora = memberOf($tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $tenant->id, 'work_center_id' => $center->id, 'user_id' => $cora->id]);
    $draft = RiskAssessment::factory()->create([
        'tenant_id' => $tenant->id, 'employee_id' => $ana->id, 'position_id' => $position->id, 'work_center_id' => $center->id,
        'scores' => ['standing_time' => 3, 'posture_change' => 2, 'surface' => 3, 'footwear' => 3, 'movement_space' => 2, 'discomfort' => 3, 'pauses' => 2],
        'other_aspects' => 'OTROS-ASPECTOS-SECRETOS', 'verified_on' => '2026-02-27', 'person_provided_health_data' => true,
    ]);
    $logged = [];
    Log::listen(function (MessageLogged $event) use (&$logged): void {
        $logged[] = json_encode([$event->message, $event->context]);
    });

    PanelSigning::sign($cora, 'acme', 'seating.assessment', $draft->id)->assertOk();
    $slug = asPerson($ana->id);
    $this->post(route('portal.seating.acknowledgments.store', $slug))->assertSessionHasNoErrors();

    $acta = Signature::query()->sole();
    expect($draft->refresh()->signature_id)->toBe($acta->id)
        ->and(RiskAcknowledgment::query()->where('assessment_id', $draft->id)->exists())->toBeTrue()
        ->and($acta->text)->toContain('Total: 18 de 21');
    $audit = AuditEntry::query()->get()->map(fn (AuditEntry $entry): string => (string) json_encode([$entry->event, $entry->metadata]))->implode("\n");
    foreach ([implode("\n", $logged), $audit] as $written) {
        expect($written)->toContain($acta->id)
            ->not->toContain('OTROS-ASPECTOS-SECRETOS')->not->toContain('Ana Ruiz')->not->toContain('"scores"')
            ->not->toContain('de 21')->not->toContain('Nivel de riesgo')->not->toContain($acta->verification_code);
    }
});
