<?php

declare(strict_types=1);

use App\Models\AuditEntry;
use App\Modules\Seating\Actions\SignAssessment;
use App\Modules\Seating\Events\RiskAssessmentSigned;
use App\Modules\Seating\Http\Controllers\AssessmentController;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\AssessmentPages;
use App\Modules\Seating\Support\AssessmentSignableSource;
use App\Modules\Seating\Support\AssessmentSnapshot;
use App\Modules\Seating\Support\AssessmentText;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Signatures\Enums\SignatureMethod;
use App\Modules\Signatures\Models\Signature;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Contracts\CompanyModules;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\EmployeeFactory;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Inertia\Testing\AssertableInertia as Assert;
use Tests\Support\PanelSigning;

mutates(AssessmentSignableSource::class, AssessmentText::class, SignAssessment::class, AssessmentSnapshot::class, AssessmentController::class, AssessmentPages::class);

/*
 * The Comisión signs the assessment in the panel (spec «Firma por documento» §7): it reads the registry with the total and the
 * level, draws its signature and confirms with the account's passkey. Without the key the assessment is not signed; the
 * assessment keeps the acta's id.
 */
beforeEach(function (): void {
    $this->travelTo('2026-03-01 12:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create(['name' => 'Planta Norte']);
    $this->position = StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Cajera']);
    $this->ana = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'name' => 'Ana Ruiz']);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'position_id' => $this->position->id]);
    $this->cora = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id, 'user_id' => $this->cora->id]);
    $this->draft = RiskAssessment::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $this->ana->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id,
        'scores' => ['standing_time' => 3, 'posture_change' => 2, 'surface' => 3, 'footwear' => 1, 'movement_space' => 2, 'discomfort' => 1, 'pauses' => 2],
        'other_aspects' => 'Ninguno.', 'verified_on' => '2026-02-27',
    ]);
});

function assessmentSource(): AssessmentSignableSource
{
    return resolve(AssessmentSignableSource::class);
}

it('hands out a draft ready to sign as a document of the account: the registry, the conditions, the total and the level', function (): void {
    $document = assessmentSource()->find('seating.assessment', $this->draft->id, Signer::account($this->cora->id));

    expect(assessmentSource()->kinds())->toBe(['seating.assessment'])
        ->and(assessmentSource()->ability())->toBe('assess-seating')
        ->and($document?->reference)->toBe($this->draft->id)
        ->and($document?->title)->toBe('Evaluación de riesgo por trabajo de pie · Cajera')
        ->and($document?->text)->toContain('VII. Persona evaluada: Ana Ruiz')
        ->and($document?->text)->toContain('XI. Evaluador (integrante de la Comisión): '.$this->cora->name)
        ->and($document?->text)->toContain('Total: 14 de 21')
        ->and($document?->text)->toContain('Nivel de riesgo: Medio')
        ->and($document?->text)->toContain('Tablas del DOF: dof-2025-07-17')
        ->and($document?->withStroke)->toBeTrue()
        ->and($document?->onTablet)->toBeFalse()
        ->and($document?->fileSha256)->toBeNull()
        ->and($document?->unsignedUrl)->toBeNull()
        ->and($document?->returnUrl)->toBe(route('tenant.seating.assessments.show', ['acme', $this->draft->id]));
});

it('a member signs the assessment with the account key and the assessment is signed with the acta id', function (): void {
    Event::fake([RiskAssessmentSigned::class]);
    Log::spy();
    $urls = PanelSigning::urls('acme', 'seating.assessment', $this->draft->id);
    $device = PanelSigning::passkey($this->cora);

    $this->actingAs($this->cora)->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page
        ->component('signatures/panel-sign')
        ->where('document.withStroke', true)
        ->where('document.text', fn (string $text): bool => str_contains($text, 'Nivel de riesgo: Medio')));
    PanelSigning::sign($this->cora, 'acme', 'seating.assessment', $this->draft->id, $device)->assertOk()->assertJson(['redirect' => $urls['show']]);

    $acta = Signature::query()->sole();
    $signed = $this->draft->refresh();
    expect($acta->kind)->toBe('seating.assessment')
        ->and($acta->reference)->toBe($this->draft->id)
        ->and($acta->signer_user_id)->toBe($this->cora->id)
        ->and($acta->method)->toBe(SignatureMethod::AccountKey)
        ->and($signed->status->value)->toBe('signed')
        ->and($signed->signature_id)->toBe($acta->id)
        ->and($signed->signed_by)->toBe($this->cora->id)
        ->and($signed->total)->toBe(14);
    $record = ['assessment_id' => $this->draft->id, 'work_center_id' => $this->center->id, 'level' => 'medium', 'signature_id' => $acta->id];
    expect(AuditEntry::query()->where('event', 'seating.assessment_signed')->sole()->metadata)->toEqual($record);
    Log::shouldHaveReceived('info')->with('seating.assessment_signed', $record)->once();
    Event::assertDispatched(RiskAssessmentSigned::class, 1);

    // Signed, the page shows the acta, and the assessment links to it.
    $this->get($urls['show'])->assertOk()->assertInertia(fn (Assert $page) => $page->where('signed.method', 'Firmado con su llave'));
    $this->get(route('tenant.seating.assessments.show', ['acme', $this->draft->id]))->assertInertia(fn (Assert $page) => $page
        ->where('actaUrl', route('tenant.signatures.print', ['acme', $acta->id])));
});

it('a non-member gets 404 at the sign page', function (): void {
    $owner = memberOf($this->tenant, TenantRole::Owner);
    $elsewhere = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => WorkCenter::factory()->for($this->tenant)->create()->id, 'user_id' => $elsewhere->id]);
    $urls = PanelSigning::urls('acme', 'seating.assessment', $this->draft->id);

    foreach ([$owner, $elsewhere] as $user) {
        PanelSigning::passkey($user);
        $this->actingAs($user)->get($urls['show'])->assertNotFound();
        PanelSigning::begin($user, 'acme', 'seating.assessment', $this->draft->id)->assertNotFound();
    }

    expect($this->draft->refresh()->status->value)->toBe('draft')->and(Signature::query()->count())->toBe(0);
});

it('an assessment whose facts changed between reading and signing is not signed', function (): void {
    $device = PanelSigning::passkey($this->cora);
    $begun = PanelSigning::begin($this->cora, 'acme', 'seating.assessment', $this->draft->id)->assertOk()->json();
    $this->position->forceFill(['tools' => 'Otra máquina'])->save();

    PanelSigning::complete($this->cora, 'acme', 'seating.assessment', $this->draft->id, $device, $begun)->assertStatus(409)->assertJson(['reason' => 'changed']);

    expect($this->draft->refresh()->status->value)->toBe('draft')
        ->and($this->draft->signature_id)->toBeNull()
        ->and(Signature::query()->count())->toBe(0);
});

it('does not sign with an acta a text other than the one the platform freezes, nor keep an acta for an assessment already signed', function (): void {
    expect(fn () => resolve(SignAssessment::class)->handle($this->draft, $this->cora->id, '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b', 'Otro texto'))->toThrow(ValidationException::class);
    expect($this->draft->refresh()->status->value)->toBe('draft');

    $document = assessmentSource()->find('seating.assessment', $this->draft->id, Signer::account($this->cora->id)) ?? throw new LogicException;
    resolve(SignAssessment::class)->handle($this->draft, $this->cora->id);

    expect(assessmentSource()->signed($document, Signer::account($this->cora->id), '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b'))->toBeFalse()
        ->and($this->draft->refresh()->signature_id)->toBeNull();
});

it('asks nothing of a person, an answer, another shape, a signed or incomplete assessment, or a company without Ley Silla', function (string $case): void {
    $signer = Signer::account($this->cora->id);
    $reference = $this->draft->id;
    $answer = [];
    match ($case) {
        'a person' => $signer = Signer::person($this->ana->id),
        'an answer' => $answer = ['agree' => true],
        'an uppercase reference' => $reference = strtoupper($reference),
        'another company' => $reference = RiskAssessment::factory()->create()->id,
        'signed' => resolve(SignAssessment::class)->handle($this->draft, $this->cora->id),
        'incomplete' => $this->draft->forceFill(['other_aspects' => null])->save(),
        'Ley Silla stopped' => resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone'))),
    };

    expect(assessmentSource()->find('seating.assessment', $reference, $signer, $answer))->toBeNull();
})->with(['a person', 'an answer', 'an uppercase reference', 'another company', 'signed', 'incomplete', 'Ley Silla stopped']);

it('lists the drafts the account may sign, and counts the ones the company waits for', function (): void {
    expect(array_map(fn ($document) => $document->reference, assessmentSource()->pendingFor(Signer::account($this->cora->id))))->toBe([$this->draft->id])
        ->and(assessmentSource()->pendingFor(Signer::account(memberOf($this->tenant, TenantRole::Owner)->id)))->toBe([])
        ->and(assessmentSource()->pendingFor(Signer::person($this->ana->id)))->toBe([])
        ->and(assessmentSource()->pendingCount())->toBe(1);

    resolve(SignAssessment::class)->handle($this->draft, $this->cora->id);

    expect(assessmentSource()->pendingCount())->toBe(0);
});

it('sends the Comisión from the button to the page that signs, after the same checks as before, and signs nothing on its own', function (): void {
    $this->actingAs($this->cora)->post(route('tenant.seating.assessments.sign', ['acme', $this->draft->id]))
        ->assertRedirect(PanelSigning::urls('acme', 'seating.assessment', $this->draft->id)['show']);
    expect($this->draft->refresh()->status->value)->toBe('draft');

    resolve(SignAssessment::class)->handle($this->draft, $this->cora->id);

    $this->post(route('tenant.seating.assessments.sign', ['acme', $this->draft->id]))->assertRedirect(route('tenant.seating.assessments.show', ['acme', $this->draft->id]));
});

it('keeps the stroke and the acta out of the props of the assessment page', function (): void {
    PanelSigning::sign($this->cora, 'acme', 'seating.assessment', $this->draft->id)->assertOk();
    $acta = Signature::query()->sole();

    $props = json_encode($this->actingAs($this->cora)->get(route('tenant.seating.assessments.show', ['acme', $this->draft->id]))->viewData('page')['props'], JSON_THROW_ON_ERROR);

    expect($props)->not->toContain('strokes')->not->toContain($acta->verification_code)->not->toContain('Nivel de riesgo: Medio');
});

it('counts only the drafts that can be signed now, never one still missing a datum or whose person left the position', function (): void {
    $other = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $other->id, 'position_id' => $this->position->id]);
    RiskAssessment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $other->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id, 'other_aspects' => null]);
    $moved = EmployeeFactory::new()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    RiskAssessment::factory()->create([
        'tenant_id' => $this->tenant->id, 'employee_id' => $moved->id, 'position_id' => $this->position->id, 'work_center_id' => $this->center->id,
        'scores' => $this->draft->scores, 'other_aspects' => 'Ninguno.', 'verified_on' => '2026-02-27',
    ]);

    expect(assessmentSource()->pendingCount())->toBe(1);
});

it('keeps no acta for a person, nor of an assessment gone or no longer complete in between', function (): void {
    $document = assessmentSource()->find('seating.assessment', $this->draft->id, Signer::account($this->cora->id));
    $acta = '6f1d2c3b-4a5e-4f60-8a7b-9c0d1e2f3a4b';

    expect($document)->not->toBeNull()
        ->and(assessmentSource()->signed($document, Signer::person($this->ana->id), $acta))->toBeFalse();

    $this->draft->forceFill(['other_aspects' => null])->save();
    expect(assessmentSource()->signed($document, Signer::account($this->cora->id), $acta))->toBeFalse()
        ->and($this->draft->refresh()->signature_id)->toBeNull();

    $this->draft->delete();
    expect(assessmentSource()->signed($document, Signer::account($this->cora->id), $acta))->toBeFalse();
});

it('counts no draft the company waits for while Ley Silla is stopped', function (): void {
    resolve(CompanyModules::class)->syncPlan($this->tenant->id, ['nom035'], CarbonImmutable::now(config('app.display_timezone')));

    expect(assessmentSource()->pendingCount())->toBe(0);
});
