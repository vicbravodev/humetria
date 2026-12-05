<?php

declare(strict_types=1);

use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Actions\RespondEquipment;
use App\Modules\Telework\Enums\EndReason;
use App\Modules\Telework\Enums\EquipmentStatus;
use App\Modules\Telework\Enums\TeleworkerStatus;
use App\Modules\Telework\Http\Controllers\PortalEquipmentController;
use App\Modules\Telework\Models\EquipmentItem;
use App\Modules\Telework\Support\EquipmentSignableSource;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Database\Factories\Telework\EquipmentItemFactory;
use Database\Factories\Telework\TeleworkerFactory;
use Illuminate\Support\Facades\Log;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PortalSigning;

mutates(EquipmentSignableSource::class, RespondEquipment::class, PortalEquipmentController::class);

/*
 * The person's answer about an item of equipment is signed (spec «Firma por documento» §7, criterio C-22): they choose in
 * their portal (received, or refused with the reason), then sign the sentence of their answer with a stroke and their key,
 * from the phone, never at the tablet. The answer is kept only when the acta is. Without a key, the answer of before.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-10 18:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'name' => 'Ana Ruiz']);
    $this->hr = memberOf($this->tenant, TenantRole::Hr);
    $this->teleworker = TeleworkerFactory::new()->active()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'work_center_id' => $this->ana->work_center_id]);
    $this->item = EquipmentItemFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $this->teleworker->id, 'kind' => 'chair', 'description' => 'Silla con soporte lumbar', 'delivered_on' => '2026-03-02']);
});

function equipmentSource(): EquipmentSignableSource
{
    return resolve(EquipmentSignableSource::class);
}

/** The person chooses their answer in the portal, which sends them to sign it. */
function chooseEquipmentAnswer(string $slug, EquipmentItem $item, array $answer): Illuminate\Testing\TestResponse
{
    return test()->post(route('portal.equipment.sign', [$slug, $item->id]), $answer);
}

it('hands out the receipt and the refusal as the sentence the person signs, never at the tablet', function (): void {
    $received = equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id), ['received' => true]);
    $refused = equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id), ['received' => false, 'reason' => '  Ya tengo una silla.  ']);

    expect(equipmentSource()->kinds())->toBe(['telework.equipment'])
        ->and(equipmentSource()->ability())->toBe('view-telework')
        ->and($received?->title)->toBe('Equipo entregado · Silla ergonómica')
        ->and($received?->text)->toBe('Recibí Silla ergonómica (Silla con soporte lumbar) el 2 de marzo de 2026.')
        ->and($received?->answer)->toBe(['received' => true])
        ->and($refused?->text)->toBe('No recibo Silla ergonómica (Silla con soporte lumbar). Motivo: Ya tengo una silla.')
        ->and($refused?->answer)->toBe(['received' => false, 'reason' => 'Ya tengo una silla.'])
        ->and(equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id), ['received' => false, 'reason' => 'No la necesito'])?->text)
        ->toBe('No recibo Silla ergonómica (Silla con soporte lumbar). Motivo: No la necesito.')
        ->and($received?->withStroke)->toBeTrue()
        ->and($received?->onTablet)->toBeFalse()
        ->and($received?->unsignedUrl)->toBe(route('portal.telework.show', 'acme'))
        ->and($received?->returnUrl)->toBe(route('portal.telework.show', 'acme'))
        ->and(equipmentSource()->pendingFor(Signer::person($this->ana->id)))->toBe([])
        ->and(equipmentSource()->pendingCount())->toBe(1);
});

it('a person signs that they received an item: the acta and the answer go together', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true])->assertRedirect(PortalSigning::urls('acme', 'telework.equipment', $this->item->id)['show']);
    expect($this->item->refresh()->status)->toBe(EquipmentStatus::Pending);
    Log::spy();

    PortalSigning::sign($this->ana, $slug, 'telework.equipment', $this->item->id, $phone)->assertOk();

    $acta = Signature::query()->sole();
    $this->item->refresh();
    expect($acta->kind)->toBe('telework.equipment')
        ->and($this->item->signature_id)->toBe($acta->id)
        ->and($this->item->status)->toBe(EquipmentStatus::Received)
        ->and($this->item->refusal_reason)->toBeNull()
        ->and($this->item->responded_ip)->toBeNull();
    Log::shouldHaveReceived('info')->with('telework.equipment_responded', ['equipment_id' => $this->item->id, 'teleworker_id' => $this->teleworker->id, 'status' => 'received', 'signature_id' => $acta->id])->once();
});

it('refusing equipment signs the reason', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => false, 'reason' => 'Ya tengo una silla.'])->assertRedirect();
    $this->get(PortalSigning::urls('acme', 'telework.equipment', $this->item->id)['show'])->assertInertia(fn (Assert $page) => $page
        ->where('document.text', 'No recibo Silla ergonómica (Silla con soporte lumbar). Motivo: Ya tengo una silla.'));

    PortalSigning::sign($this->ana, $slug, 'telework.equipment', $this->item->id, $phone)->assertOk();

    $this->item->refresh();
    expect($this->item->status)->toBe(EquipmentStatus::Refused)
        ->and($this->item->refusal_reason)->toBe('Ya tengo una silla.')
        ->and($this->item->signature_id)->toBe(Signature::query()->sole()->id);
});

it('asks for the reason of a refusal, at most 500 characters, before signing', function (array $answer, string $field): void {
    PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);

    chooseEquipmentAnswer($slug, $this->item, $answer)->assertSessionHasErrors($field);

    expect(equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id)))->toBeNull();
})->with([
    'no reason' => [['received' => false], 'reason'],
    'a blank reason' => [['received' => false, 'reason' => '   '], 'reason'],
    'a reason of 501' => [['received' => false, 'reason' => str_repeat('a', 501)], 'reason'],
    'no answer' => [[], 'received'],
]);

it('takes a reason of exactly 500 characters', function (): void {
    $found = equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id), ['received' => false, 'reason' => str_repeat('a', 500)]);

    expect($found?->answer)->toBe(['received' => false, 'reason' => str_repeat('a', 500)]);
});

it('asks it only of the person it was delivered to, while it waits and NOM-037 is in use', function (string $case): void {
    $reference = $this->item->id;
    $signer = Signer::person($this->ana->id);
    $answer = ['received' => true];
    match ($case) {
        'another person' => $signer = Signer::person(EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id])->id),
        'an account' => $signer = Signer::account($this->hr->id),
        'no answer' => $answer = [],
        'an answer of another shape' => $answer = ['received' => 'quizá'],
        'a refusal without reason' => $answer = ['received' => false, 'reason' => ' '],
        'a reason of 501' => $answer = ['received' => false, 'reason' => str_repeat('a', 501)],
        'an uppercase reference' => $reference = strtoupper($reference),
        'answered' => $this->item->forceFill(['status' => EquipmentStatus::Received, 'responded_at' => now()])->save(),
        'the period ended' => $this->teleworker->forceFill(['status' => TeleworkerStatus::Ended, 'ended_at' => now(), 'end_reason' => EndReason::Other])->save(),
        'the person left' => $this->ana->forceFill(['deactivated_at' => now()])->save(),
        'NOM-037 stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
        'another company' => $reference = EquipmentItemFactory::new()->create()->id,
    };

    expect(equipmentSource()->find('telework.equipment', $reference, $signer, $answer))->toBeNull();
})->with(['another person', 'an account', 'no answer', 'an answer of another shape', 'a refusal without reason', 'a reason of 501', 'an uppercase reference', 'answered', 'the period ended', 'the person left', 'NOM-037 stopped', 'another company']);

it('lets a person without a key answer without a signature, and sends one with a key to sign', function (): void {
    $slug = asPerson($this->ana->id);
    $this->get(route('portal.telework.show', $slug))->assertInertia(fn (Assert $page) => $page->where('hasKey', false));
    PortalSigning::phone($this->ana);

    $this->post(route('portal.equipment.respond', [$slug, $this->item->id]), ['received' => true])->assertStatus(409);

    expect($this->item->refresh()->status)->toBe(EquipmentStatus::Pending);
});

it('prints the acta only to whoever manages telework', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true]);
    PortalSigning::sign($this->ana, $slug, 'telework.equipment', $this->item->id, $phone)->assertOk();
    $acta = Signature::query()->sole();

    $this->actingAs($this->hr)->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
    $this->actingAs(memberOf($this->tenant, TenantRole::Committee))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
    $this->actingAs(memberOf($this->tenant, TenantRole::Viewer))->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertNotFound();
});

it('counts in the dossier how each answer about equipment was signed', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true]);
    PortalSigning::sign($this->ana, $slug, 'telework.equipment', $this->item->id, $phone)->assertOk();
    EquipmentItemFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $this->teleworker->id, 'status' => EquipmentStatus::Refused, 'refusal_reason' => 'No la necesito.', 'responded_at' => now()]);
    $center = WorkCenter::query()->findOrFail($this->ana->work_center_id);

    $this->actingAs($this->hr)->get(route('tenant.telework.dossier', ['acme', $center->id]))->assertInertia(fn (Assert $page) => $page
        ->where('signatures', 'Respuestas sobre equipo: Firmado con su llave: 1 · Confirmación sin firma: 1. Cada acta de firma se verifica con su folio y su código QR.'));
});

it('keeps nothing when the person answered in between: the acta goes with the answer or not at all', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true]);
    $begun = PortalSigning::begin($slug, 'telework.equipment', $this->item->id)->assertOk()->json();
    resolve(RespondEquipment::class)->byEmployee($this->ana->id, $this->item->id, false, 'No la necesito.', '203.0.113.9');

    PortalSigning::complete($this->ana, $slug, 'telework.equipment', $this->item->id, $phone, $begun)->assertStatus(409);

    $this->item->refresh();
    expect(Signature::query()->count())->toBe(0)
        ->and($this->item->signature_id)->toBeNull()
        ->and($this->item->status)->toBe(EquipmentStatus::Refused)
        ->and($this->item->refusal_reason)->toBe('No la necesito.');
});

it('refuses to record an acta once the item can no longer take the answer, and changes nothing', function (string $case): void {
    $found = equipmentSource()->find('telework.equipment', $this->item->id, Signer::person($this->ana->id), ['received' => true]) ?? throw new LogicException('Not handed out.');
    match ($case) {
        'answered' => resolve(RespondEquipment::class)->byEmployee($this->ana->id, $this->item->id, false, 'No la necesito.', '203.0.113.9'),
        'the period ended' => $this->teleworker->forceFill(['status' => TeleworkerStatus::Ended, 'ended_at' => now(), 'end_reason' => EndReason::Other])->save(),
    };
    $before = $this->item->refresh()->only(['status', 'refusal_reason', 'responded_at', 'responded_ip', 'signature_id']);

    expect(equipmentSource()->signed($found, Signer::person($this->ana->id), '00000000-0000-4000-8000-000000000001'))->toBeFalse()
        ->and($this->item->refresh()->only(['status', 'refusal_reason', 'responded_at', 'responded_ip', 'signature_id']))->toEqual($before);
})->with(['answered', 'the period ended']);

it('saves the answer that was signed, even if another is chosen while signing', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true]);
    $begun = PortalSigning::begin($slug, 'telework.equipment', $this->item->id)->assertOk()->json();
    chooseEquipmentAnswer($slug, $this->item, ['received' => false, 'reason' => 'Ya tengo una silla.']);

    PortalSigning::complete($this->ana, $slug, 'telework.equipment', $this->item->id, $phone, $begun)->assertOk();

    $this->item->refresh();
    expect($this->item->status)->toBe(EquipmentStatus::Received)
        ->and($this->item->refusal_reason)->toBeNull()
        ->and($this->item->signature_id)->toBe(Signature::query()->sole()->id)
        ->and(Signature::query()->sole()->kind)->toBe('telework.equipment');
});

it('shows RH how the person answered: an acta by its level and folio, with the link to print it', function (): void {
    $phone = PortalSigning::phone($this->ana);
    $slug = asPerson($this->ana->id);
    chooseEquipmentAnswer($slug, $this->item, ['received' => true]);
    PortalSigning::sign($this->ana, $slug, 'telework.equipment', $this->item->id, $phone)->assertOk();
    $acta = Signature::query()->sole();
    EquipmentItemFactory::new()->create(['tenant_id' => $this->tenant->id, 'teleworker_id' => $this->teleworker->id, 'delivered_on' => '2026-03-05', 'status' => EquipmentStatus::Refused, 'refusal_reason' => 'No la necesito.', 'responded_at' => now()]);

    $this->actingAs($this->hr)->get(route('tenant.telework.teleworkers.show', ['acme', $this->teleworker->id]))->assertOk()->assertInertia(fn (Assert $page) => $page
        ->where('teleworker.equipment.0.id', $this->item->id)
        ->where('teleworker.equipment.0.acta', ['label' => 'Firmado con su llave · folio '.App\Modules\Signatures\Support\SignatureFolio::of($acta), 'url' => route('tenant.signatures.print', ['acme', $acta->id])])
        ->where('teleworker.equipment.1.acta', null));
    $this->get(route('tenant.signatures.print', ['acme', $acta->id]))->assertOk();
});
