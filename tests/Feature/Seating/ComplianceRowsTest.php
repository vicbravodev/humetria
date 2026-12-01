<?php

declare(strict_types=1);

use App\Models\User;
use App\Modules\Instruments\Data\RiskLevel;
use App\Modules\Organization\Models\Employee;
use App\Modules\Seating\Enums\MeasureStatus;
use App\Modules\Seating\Enums\RegulationStatus;
use App\Modules\Seating\Enums\RowState;
use App\Modules\Seating\Enums\SeatCondition;
use App\Modules\Seating\Models\InternalRegulation;
use App\Modules\Seating\Models\MedicalReferral;
use App\Modules\Seating\Models\PauseAgreement;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAcknowledgment;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\SeatingDocument;
use App\Modules\Seating\Models\SeatingProfile;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Seating\Support\ComplianceRow;
use App\Modules\Seating\Support\ComplianceRows;
use App\Modules\Telework\Models\CommitteeAssignment;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use Illuminate\Support\Carbon;

mutates(ComplianceRows::class);

/**
 * A center that meets every requirement but the people's: one position with result B (so R5 and R11 apply) holding one
 * person, its seats, rest area, pause agreement, regulation, diagnosis and Comisión. `assess()` gives the person a signed,
 * confirmed assessment with its minutes. A signed assessment is final, so each variant is a new one.
 */
beforeEach(function (): void {
    Carbon::setTestNow('2026-11-02 17:00:00');
    $this->tenant = Tenant::factory()->create(['slug' => 'acme']);
    workIn($this->tenant);
    $this->center = WorkCenter::factory()->for($this->tenant)->create();
    $this->where = ['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id];
    SeatingProfile::factory()->create($this->where);
    $this->position = StandingPosition::factory()->nearby()->create($this->where + ['max_people_at_once' => 2]);
    $this->person = Employee::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $this->center->id]);
    PositionAssignment::factory()->create(['tenant_id' => $this->tenant->id, 'employee_id' => $this->person->id, 'position_id' => $this->position->id]);
    Seat::factory()->create($this->where + ['position_id' => $this->position->id, 'quantity' => 2]);
    Seat::factory()->restArea()->create($this->where + ['signposted' => true]);
    SeatingDocument::factory()->create($this->where + ['kind' => 'diagnosis_program']);
    PauseAgreement::factory()->create($this->where + ['position_id' => $this->position->id]);
    InternalRegulation::factory()->distributed()->create($this->where);
    $committee = memberOf($this->tenant, TenantRole::Committee);
    CommitteeAssignment::factory()->create($this->where + ['user_id' => $committee->id]);
});

/**
 * @param  array<string, mixed>  $attributes
 */
function assess(object $test, array $attributes = [], bool $confirmed = true): RiskAssessment
{
    $minutes = SeatingDocument::factory()->create($test->where);
    $assessment = RiskAssessment::factory()->signed()->create($test->where + $attributes + [
        'employee_id' => $test->person->id, 'position_id' => $test->position->id, 'recorded_in_document_id' => $minutes->id, 'signed_at' => '2026-10-02 12:00:00',
    ]);

    if ($confirmed) {
        RiskAcknowledgment::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $assessment->employee_id, 'assessment_id' => $assessment->id]);
    }

    return $assessment;
}

function row(object $test, string $key): ComplianceRow
{
    return collect(resolve(ComplianceRows::class)->for($test->center->id))->firstWhere('key', $key) ?? throw new LogicException("No row {$key}.");
}

/** @param array<string, mixed> $attributes */
function extraPerson(object $test, ?StandingPosition $position = null, array $attributes = []): Employee
{
    $person = Employee::factory()->create(['tenant_id' => $test->tenant->id, 'work_center_id' => $test->center->id]);
    PositionAssignment::factory()->create(['tenant_id' => $test->tenant->id, 'employee_id' => $person->id, 'position_id' => ($position ?? $test->position)->id] + $attributes);

    return $person;
}

it('gives thirteen rows, r1 to r13, all met in a center that meets them', function (): void {
    assess($this);
    $rows = resolve(ComplianceRows::class)->for($this->center->id);

    expect(array_map(fn (ComplianceRow $row): string => $row->key, $rows))->toBe(array_map(fn (int $number): string => "r{$number}", range(1, 13)))
        ->and(array_map(fn (ComplianceRow $row): RowState => $row->state, $rows))->each->toBe(RowState::Met)
        ->and(array_map(fn (ComplianceRow $row): int => $row->count, $rows))->each->toBe(0)
        ->and(array_map(fn (ComplianceRow $row): bool => $row->since === null, $rows))->each->toBeTrue();
});

it('r1: asks for the sector declaration and the positions', function (): void {
    expect(row($this, 'r1')->state)->toBe(RowState::Met);

    SeatingProfile::query()->delete();
    expect(row($this, 'r1')->state)->toBe(RowState::Missing)->and(row($this, 'r1')->count)->toBe(1);
});

it('r1: is missing without positions, unless the center declares none with a date', function (): void {
    PositionAssignment::query()->delete();
    Seat::query()->delete();
    PauseAgreement::query()->delete();
    StandingPosition::query()->delete();

    expect(row($this, 'r1')->state)->toBe(RowState::Missing);

    SeatingProfile::query()->update(['no_standing_positions' => true]);
    expect(row($this, 'r1')->state)->toBe(RowState::Met);
});

it('r1: warns of a position nobody holds, and counts one with a nature that forbids sitting as documented', function (): void {
    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r1')->state)->toBe(RowState::Warning)->and(row($this, 'r1')->count)->toBe(1);

    StandingPosition::query()->where('id', '!=', $this->position->id)->update(['nature_allows' => false, 'nature_reason' => 'Línea de soldadura.', 'placement' => null]);
    expect(row($this, 'r1')->state)->toBe(RowState::Met);
});

it('r2: needs a current signed assessment for each person of an eligible position', function (): void {
    expect(row($this, 'r2')->state)->toBe(RowState::Missing)->and(row($this, 'r2')->count)->toBe(1)->and(row($this, 'r2')->since?->toDateString())->toBe('2026-10-02');

    RiskAssessment::factory()->create($this->where + ['employee_id' => $this->person->id, 'position_id' => $this->position->id]);
    expect(row($this, 'r2')->state)->toBe(RowState::Missing);

    assess($this);
    expect(row($this, 'r2')->state)->toBe(RowState::Met);
});

// C-07: positions registered with nobody assigned leave nobody to assess yet: never «Cumple».
it('r2: is pending while the positions have nobody assigned', function (): void {
    PositionAssignment::query()->update(['ends_on' => '2026-10-15']);

    expect(row($this, 'r2')->state)->toBe(RowState::Pending)->and(row($this, 'r2')->count)->toBe(0);
});

it('r2: warns when a signed assessment is due again or a year old', function (): void {
    $assessment = assess($this);
    RiskAssessment::query()->whereKey($assessment->id)->update(['reassessment_due' => true]);
    expect(row($this, 'r2')->state)->toBe(RowState::Warning)->and(row($this, 'r2')->count)->toBe(1)->and(row($this, 'r2')->since?->toDateString())->toBe('2026-10-02');
});

it('r2: warns at a year after the signature and not before, and a newer assessment replaces the older one', function (): void {
    assess($this, ['signed_at' => '2025-11-03 12:00:00']);
    expect(row($this, 'r2')->state)->toBe(RowState::Met);

    $this->travelTo(Carbon::parse('2026-11-03 18:00:00'));
    expect(row($this, 'r2')->state)->toBe(RowState::Warning);

    assess($this, ['signed_at' => '2026-11-03 12:00:00']);
    expect(row($this, 'r2')->state)->toBe(RowState::Met);
});

it('r2: leaves out people no longer in a position', function (): void {
    extraPerson($this, null, ['starts_on' => '2026-01-01', 'ends_on' => '2026-06-01']);
    assess($this);

    expect(row($this, 'r2')->state)->toBe(RowState::Met);
});

// C-03 and Quinta D: the nature of the work exempts a position from the seat and the pauses, never its people from the assessment.
it('r2, r7 and r8: judge the people of a position whose nature does not allow sitting like everyone else', function (): void {
    $exempt = StandingPosition::factory()->create($this->where + ['nature_allows' => false, 'nature_reason' => 'Línea de soldadura.', 'placement' => null]);
    $welder = extraPerson($this, $exempt);
    assess($this);

    expect(row($this, 'r2')->state)->toBe(RowState::Missing)->and(row($this, 'r2')->count)->toBe(1);

    $minutes = SeatingDocument::factory()->create($this->where);
    RiskAssessment::factory()->signed()->create($this->where + [
        'employee_id' => $welder->id, 'position_id' => $exempt->id, 'recorded_in_document_id' => $minutes->id, 'signed_at' => '2026-10-02 12:00:00',
        'level' => RiskLevel::High, 'total' => 19, 'scores' => [...array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses'], 3), 'discomfort' => 1],
    ]);

    expect(row($this, 'r2')->state)->toBe(RowState::Met)
        ->and(row($this, 'r7')->state)->toBe(RowState::Missing)
        ->and(row($this, 'r8')->state)->toBe(RowState::Missing)
        ->and(row($this, 'r4')->state)->toBe(RowState::Met);
});

// C-03: every row but R1 of a center that declared nobody stands does not apply, for that reason; R5 and R11 elsewhere, because
// no position has its seat apart.
it('says why each requirement does not apply', function (): void {
    $empty = WorkCenter::factory()->for($this->tenant)->create();
    SeatingProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id, 'no_standing_positions' => true]);
    $rows = collect(resolve(ComplianceRows::class)->for($empty->id))->keyBy('key');

    expect($rows['r1']->state)->toBe(RowState::Met)->and($rows['r1']->reason)->toBeNull()
        ->and($rows->except('r1')->every(fn (ComplianceRow $row): bool => $row->state === RowState::NotApplicable && $row->reason === 'el centro declaró que nadie trabaja de pie'))->toBeTrue();

    StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id]);
    $rows = collect(resolve(ComplianceRows::class)->for($empty->id))->keyBy('key');
    expect($rows['r5']->reason)->toBe('ningún puesto con resultado B o C')
        ->and($rows['r11']->reason)->toBe('ningún puesto con resultado B o C')
        ->and($rows['r2']->reason)->toBeNull();
});

it('r3: wants the minutes of every signed assessment', function (): void {
    assess($this);
    expect(row($this, 'r3')->state)->toBe(RowState::Met);

    assess($this, ['recorded_in_document_id' => null]);

    expect(row($this, 'r3')->state)->toBe(RowState::Missing)->and(row($this, 'r3')->count)->toBe(1)->and(row($this, 'r3')->since?->toDateString())->toBe('2026-10-02');
});

it('r4: wants seats in each eligible position, warning when they are fewer than the people at once or need repair', function (): void {
    Seat::query()->where('use', 'rest_area')->delete();
    Seat::query()->where('position_id', $this->position->id)->update(['quantity' => 1]);
    expect(row($this, 'r4')->state)->toBe(RowState::Warning);

    Seat::query()->where('position_id', $this->position->id)->update(['quantity' => 2, 'condition' => SeatCondition::NeedsRepair]);
    expect(row($this, 'r4')->state)->toBe(RowState::Warning)->and(row($this, 'r4')->count)->toBe(1);

    Seat::query()->where('position_id', $this->position->id)->update(['condition' => SeatCondition::OutOfService]);
    expect(row($this, 'r4')->state)->toBe(RowState::Missing)->and(row($this, 'r4')->count)->toBe(1);

    Seat::query()->where('position_id', $this->position->id)->update(['condition' => SeatCondition::Good]);
    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r4')->state)->toBe(RowState::Missing);
});

// C-01 and Figura 1: a result B or C puts the seat apart from the workstation, so a shared rest seat serves the position.
it('r4: counts a shared rest seat for a position with result B or C, never for one with result A', function (): void {
    Seat::query()->where('position_id', $this->position->id)->delete();
    Seat::query()->where('use', 'rest_area')->update(['quantity' => 2]);
    expect(row($this, 'r4')->state)->toBe(RowState::Met);

    Seat::query()->where('use', 'rest_area')->update(['quantity' => 1]);
    expect(row($this, 'r4')->state)->toBe(RowState::Warning)->and(row($this, 'r4')->count)->toBe(1);

    Seat::query()->where('use', 'rest_area')->update(['condition' => SeatCondition::OutOfService]);
    expect(row($this, 'r4')->state)->toBe(RowState::Missing)->and(row($this, 'r4')->count)->toBe(1);

    Seat::query()->where('use', 'rest_area')->update(['condition' => SeatCondition::Good, 'quantity' => 2]);
    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r4')->state)->toBe(RowState::Missing)->and(row($this, 'r4')->count)->toBe(1);
});

it('r4: does not count the rest seat of another position for a position with result B or C', function (): void {
    Seat::query()->where('position_id', $this->position->id)->delete();
    $other = StandingPosition::factory()->create($this->where);
    Seat::query()->where('use', 'rest_area')->update(['quantity' => 2, 'position_id' => $other->id]);

    expect(row($this, 'r4')->state)->toBe(RowState::Missing)->and(row($this, 'r4')->count)->toBe(1);
});

it('r4: leaves out a position whose nature does not allow sitting', function (): void {
    Seat::query()->delete();
    StandingPosition::query()->update(['nature_allows' => false, 'nature_reason' => 'Línea de soldadura.', 'placement' => null]);

    expect(row($this, 'r4')->state)->toBe(RowState::Met);
});

it('r5: wants a rest seat for the positions with result B or C only', function (): void {
    Seat::query()->where('use', 'rest_area')->delete();
    expect(row($this, 'r5')->state)->toBe(RowState::Missing)->and(row($this, 'r5')->count)->toBe(1);

    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r5')->count)->toBe(1);

    StandingPosition::factory()->withinCenter()->create($this->where);
    expect(row($this, 'r5')->count)->toBe(2);

    Seat::factory()->restArea()->create($this->where + ['signposted' => true]);
    expect(row($this, 'r5')->state)->toBe(RowState::Met);
});

it('r5: does not count a rest seat out of service, and leaves out the nature that forbids sitting', function (): void {
    Seat::query()->where('use', 'rest_area')->update(['condition' => SeatCondition::OutOfService]);
    expect(row($this, 'r5')->state)->toBe(RowState::Missing);

    StandingPosition::query()->update(['nature_allows' => false, 'nature_reason' => 'Línea de soldadura.', 'placement' => null]);
    expect(row($this, 'r5')->state)->toBe(RowState::Pending);
});

it('r6: wants every seat away from the workstation signposted', function (): void {
    Seat::query()->where('use', 'rest_area')->update(['signposted' => false]);
    expect(row($this, 'r6')->state)->toBe(RowState::Missing)->and(row($this, 'r6')->count)->toBe(1);

    Seat::query()->where('use', 'rest_area')->update(['condition' => SeatCondition::OutOfService]);
    expect(row($this, 'r6')->state)->toBe(RowState::Met);

    Seat::query()->where('use', 'rest_area')->update(['condition' => SeatCondition::Good, 'signposted' => true]);
    Seat::factory()->create($this->where + ['position_id' => null]);
    expect(row($this, 'r6')->state)->toBe(RowState::Missing);
});

it('r6: does not ask a seat at the workstation itself to be signposted', function (): void {
    Seat::query()->where('position_id', $this->position->id)->update(['signposted' => false]);

    expect(row($this, 'r6')->state)->toBe(RowState::Met);
});

it('r7: wants a measure that is not cancelled for each Medium or High assessment, and warns of an overdue one', function (): void {
    $assessment = assess($this, ['level' => RiskLevel::Medium, 'total' => 10]);
    expect(row($this, 'r7')->state)->toBe(RowState::Missing)->and(row($this, 'r7')->count)->toBe(1)->and(row($this, 'r7')->since?->toDateString())->toBe('2026-10-02');

    $measure = PreventiveMeasure::factory()->create($this->where + ['assessment_id' => $assessment->id, 'position_id' => null, 'status' => MeasureStatus::Cancelled]);
    expect(row($this, 'r7')->state)->toBe(RowState::Missing);

    $measure->update(['status' => MeasureStatus::Planned, 'due_on' => '2026-12-01', 'owner_user_id' => User::factory()->create()->id]);
    expect(row($this, 'r7')->state)->toBe(RowState::Met);

    $measure->update(['due_on' => '2026-11-01']);
    expect(row($this, 'r7')->state)->toBe(RowState::Warning)->and(row($this, 'r7')->count)->toBe(1)->and(row($this, 'r7')->since?->toDateString())->toBe('2026-11-01');

    $measure->update(['status' => MeasureStatus::Done]);
    expect(row($this, 'r7')->state)->toBe(RowState::Met);
});

it('r7: accepts a measure of the position as covering its people, and asks nothing of a Low assessment', function (): void {
    assess($this);
    expect(row($this, 'r7')->state)->toBe(RowState::Met);

    $high = assess($this, ['level' => RiskLevel::High, 'total' => 18, 'signed_at' => '2026-10-20 12:00:00']);
    expect(row($this, 'r7')->state)->toBe(RowState::Missing);

    PreventiveMeasure::factory()->create($this->where + ['position_id' => $this->position->id, 'owner_user_id' => User::factory()->create()->id, 'due_on' => '2026-12-01']);
    expect(row($this, 'r7')->state)->toBe(RowState::Met)->and($high->level)->toBe(RiskLevel::High);
});

// C-10 and Quinta G: a measure still to be done is a plan only with someone who answers for it and a date to keep.
it('r7: does not count a planned or ongoing measure without its owner or its due date', function (MeasureStatus $status, bool $owner, bool $due, RowState $state): void {
    $assessment = assess($this, ['level' => RiskLevel::Medium, 'total' => 10]);
    PreventiveMeasure::factory()->create($this->where + [
        'assessment_id' => $assessment->id, 'position_id' => null, 'status' => $status,
        'owner_user_id' => $owner ? User::factory()->create()->id : null, 'due_on' => $due ? '2026-12-01' : null,
    ]);

    expect(row($this, 'r7')->state)->toBe($state);
})->with([
    'planned, both' => [MeasureStatus::Planned, true, true, RowState::Met],
    'planned, no owner' => [MeasureStatus::Planned, false, true, RowState::Missing],
    'planned, no date' => [MeasureStatus::Planned, true, false, RowState::Missing],
    'in progress, no owner' => [MeasureStatus::InProgress, false, true, RowState::Missing],
    'in progress, both' => [MeasureStatus::InProgress, true, true, RowState::Met],
    'done, neither' => [MeasureStatus::Done, false, false, RowState::Met],
]);

it('r7: counts a measure of the position from before the assessment only once it is done', function (): void {
    PreventiveMeasure::factory()->create($this->where + ['position_id' => $this->position->id, 'owner_user_id' => User::factory()->create()->id, 'due_on' => '2026-12-01', 'created_at' => '2026-09-01 12:00:00']);
    $assessment = assess($this, ['level' => RiskLevel::High, 'total' => 18]);

    expect(row($this, 'r7')->state)->toBe(RowState::Missing);

    PreventiveMeasure::query()->update(['status' => MeasureStatus::Done]);
    expect(row($this, 'r7')->state)->toBe(RowState::Met);

    PreventiveMeasure::query()->update(['status' => MeasureStatus::InProgress, 'created_at' => $assessment->signed_at]);
    expect(row($this, 'r7')->state)->toBe(RowState::Met);
});

// As for R9, the assessment dates from its verification: a measure registered that day, before the signature, answers it.
it('r7: dates a measure of the position against the day the assessment was verified, in Mexico City', function (string $createdAt, RowState $state): void {
    PreventiveMeasure::factory()->create($this->where + ['position_id' => $this->position->id, 'status' => MeasureStatus::InProgress, 'owner_user_id' => User::factory()->create()->id, 'due_on' => '2026-12-01', 'created_at' => $createdAt]);
    assess($this, ['level' => RiskLevel::High, 'total' => 18, 'verified_on' => '2026-10-01']);

    expect(row($this, 'r7')->state)->toBe($state);
})->with([
    'the day of the visit' => ['2026-10-01 18:00:00', RowState::Met],
    'the night before, in Mexico City' => ['2026-10-01 05:00:00', RowState::Missing],
]);

it('r8: wants the confirmation of every person with a signed assessment', function (): void {
    assess($this, ['signed_at' => '2026-09-01 12:00:00']);
    expect(row($this, 'r8')->state)->toBe(RowState::Met);

    assess($this, confirmed: false);

    expect(row($this, 'r8')->state)->toBe(RowState::Missing)->and(row($this, 'r8')->count)->toBe(1)->and(row($this, 'r8')->since?->toDateString())->toBe('2026-10-02');
});

it('r9: wants a referral, or the note that none was needed, for each person with discomfort at 3', function (): void {
    assess($this, ['scores' => [...array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses'], 1), 'discomfort' => 3]]);

    expect(row($this, 'r9')->state)->toBe(RowState::Missing)->and(row($this, 'r9')->count)->toBe(1)->and(row($this, 'r9')->since?->toDateString())->toBe('2026-10-02');

    $note = MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred' => false, 'note' => 'Evaluada, sin canalización.']);
    expect(row($this, 'r9')->state)->toBe(RowState::Met);

    $note->update(['referred' => true]);
    expect(row($this, 'r9')->state)->toBe(RowState::Met);
});

// Quinta J: the signs found by the current assessment are the ones to refer; an older referral answered older signs.
it('r9: counts only a referral made on or after the verification of the current assessment', function (): void {
    $discomfort = [...array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses'], 1), 'discomfort' => 3];
    assess($this, ['scores' => $discomfort, 'verified_on' => '2025-10-01', 'signed_at' => '2025-10-02 12:00:00']);
    MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred_on' => '2025-10-01']);
    expect(row($this, 'r9')->state)->toBe(RowState::Met);

    assess($this, ['scores' => $discomfort, 'verified_on' => '2026-10-02']);
    expect(row($this, 'r9')->state)->toBe(RowState::Missing)->and(row($this, 'r9')->count)->toBe(1);

    MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred_on' => '2026-10-01']);
    expect(row($this, 'r9')->state)->toBe(RowState::Missing);

    MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred_on' => '2026-10-02']);
    expect(row($this, 'r9')->state)->toBe(RowState::Met);
});

it('r9: without a verification date, counts from the day of the signature in Mexico City', function (): void {
    assess($this, ['scores' => [...array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses'], 1), 'discomfort' => 3], 'verified_on' => null, 'signed_at' => '2026-10-02 03:00:00']);
    MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred_on' => '2026-09-30']);
    expect(row($this, 'r9')->state)->toBe(RowState::Missing);

    MedicalReferral::factory()->create($this->where + ['employee_id' => $this->person->id, 'referred_on' => '2026-10-01']);
    expect(row($this, 'r9')->state)->toBe(RowState::Met);
});

it('r9: does not count the referral of another person', function (): void {
    assess($this, ['scores' => [...array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses'], 1), 'discomfort' => 3]]);
    MedicalReferral::factory()->create($this->where + ['employee_id' => extraPerson($this)->id, 'referred_on' => '2026-10-20']);

    expect(row($this, 'r9')->state)->toBe(RowState::Missing);
});

it('r9: asks nothing of a person whose discomfort is below 3', function (): void {
    assess($this, ['scores' => array_fill_keys(['standing_time', 'posture_change', 'surface', 'footwear', 'movement_space', 'pauses', 'discomfort'], 2)]);

    expect(row($this, 'r9')->state)->toBe(RowState::Met);
});

it('r10: goes from missing to met as the regulation is signed, deposited and distributed', function (string $stage, array $parts, RowState $expected): void {
    InternalRegulation::query()->delete();
    $regulation = InternalRegulation::factory();
    $regulation = match ($stage) {
        'draft' => $regulation,
        'signed' => $regulation->state(['status' => RegulationStatus::Signed, 'signed_on' => '2026-08-01', 'file_path' => 'regulations/rit.pdf']),
        'deposited' => $regulation->state(['status' => RegulationStatus::Deposited, 'signed_on' => '2026-08-01', 'file_path' => 'regulations/rit.pdf', 'deposited_on' => '2026-09-01', 'deposit_folio' => 'F-1']),
        'distributed' => $regulation->distributed(),
    };
    $regulation->create($this->where + ($parts === [] ? [] : ['parts' => $parts]));

    expect(row($this, 'r10')->state)->toBe($expected);
})->with(function (): array {
    $full = ['risk_factors' => 'a', 'pauses' => 'b', 'seat_location' => 'c', 'usage_rule' => 'd'];

    return [
        'draft' => ['draft', [], RowState::Missing],
        'a part empty' => ['distributed', [...$full, 'pauses' => '  '], RowState::Missing],
        // LFT 424 IV and C-13: the regulation takes effect from its deposit; signed only, it is not in force yet.
        'signed only' => ['signed', [], RowState::Missing],
        'deposited, not distributed' => ['deposited', [], RowState::Warning],
        'distributed' => ['distributed', [], RowState::Met],
    ];
});

it('r10: names the step of the regulation that is really missing, in the words of the inspection', function (?string $stage, array $parts, ?string $detail): void {
    InternalRegulation::query()->delete();
    $signed = ['signed_on' => '2026-08-01', 'file_path' => 'regulations/rit.pdf'];
    $factory = match ($stage) {
        null => null,
        'draft' => InternalRegulation::factory(),
        'signed' => InternalRegulation::factory()->state(['status' => RegulationStatus::Signed, ...$signed]),
        'deposited' => InternalRegulation::factory()->state(['status' => RegulationStatus::Deposited, ...$signed, 'deposited_on' => '2026-09-01', 'deposit_folio' => 'F-1']),
        'distributed' => InternalRegulation::factory()->distributed(),
    };
    $factory?->create([...$this->where, 'parts' => ['risk_factors' => 'a', 'pauses' => 'b', 'seat_location' => 'c', 'usage_rule' => 'd', ...$parts]]);
    $center = new App\Modules\Tenancy\Data\WorkCenterSummary($this->where['work_center_id'], 'Planta', false, 'Ensamble');

    $page = resolve(App\Modules\Seating\Support\RoutePages::class)->inspection($this->tenant, $center, [row($this, 'r10')]);

    expect([...$page['ready'], ...$page['missing']][0]['detail'])->toBe($detail)
        ->and(row($this, 'r10')->count)->toBe($detail === null ? 0 : 1);
})->with([
    'no regulation' => [null, [], 'Falta completarlo y firmarlo'],
    'a draft with a part empty' => ['draft', ['pauses' => '  '], 'Falta completarlo y firmarlo'],
    'a complete draft' => ['draft', [], 'Falta firmarlo'],
    'signed' => ['signed', [], 'Falta depositarlo'],
    'deposited' => ['deposited', [], 'Falta repartirlo'],
    'distributed' => ['distributed', [], null],
    'signed, with a part empty' => ['signed', ['usage_rule' => ''], 'Falta completarlo'],
    'distributed, with a part empty' => ['distributed', ['usage_rule' => ''], 'Falta completarlo'],
]);

it('r10: is missing without a regulation', function (): void {
    InternalRegulation::query()->delete();

    expect(row($this, 'r10')->state)->toBe(RowState::Missing)->and(row($this, 'r10')->count)->toBe(1);
});

it('r11: wants a pause agreement for each position with result B or C only', function (): void {
    PauseAgreement::query()->delete();
    expect(row($this, 'r11')->state)->toBe(RowState::Missing)->and(row($this, 'r11')->count)->toBe(1);

    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r11')->count)->toBe(1);

    StandingPosition::factory()->withinCenter()->create($this->where);
    expect(row($this, 'r11')->count)->toBe(2);

    PauseAgreement::factory()->create($this->where + ['position_id' => $this->position->id]);
    expect(row($this, 'r11')->count)->toBe(1);
});

it('r12: wants the document where the analysis was put together', function (): void {
    SeatingDocument::query()->where('kind', 'diagnosis_program')->delete();
    expect(row($this, 'r12')->state)->toBe(RowState::Missing)->and(row($this, 'r12')->count)->toBe(1);

    SeatingDocument::factory()->create($this->where + ['kind' => 'other']);
    expect(row($this, 'r12')->state)->toBe(RowState::Missing);
});

it('r13: wants at least one member of the Comisión assigned to the center', function (): void {
    CommitteeAssignment::query()->delete();

    expect(row($this, 'r13')->state)->toBe(RowState::Missing)->and(row($this, 'r13')->count)->toBe(1);
});

it('counts the rows of this center only', function (): void {
    $other = WorkCenter::factory()->for($this->tenant)->create();

    expect(collect(resolve(ComplianceRows::class)->for($other->id))->firstWhere('key', 'r1')?->state)->toBe(RowState::Missing);
});

it('does not call met what has no assessment to look at', function (): void {
    expect(row($this, 'r2')->state)->toBe(RowState::Missing);

    foreach (['r3', 'r7', 'r8', 'r9'] as $key) {
        expect(row($this, $key)->state)->toBe(RowState::Pending)->and(row($this, $key)->count)->toBe(0);
    }
});

it('keeps them met once an assessment is signed', function (): void {
    assess($this);

    foreach (['r3', 'r7', 'r8', 'r9'] as $key) {
        expect(row($this, $key)->state)->toBe(RowState::Met);
    }
});

it('waits for a Figura 1 placement before judging measures and pauses', function (): void {
    StandingPosition::query()->update(['nature_allows' => false, 'nature_reason' => 'Línea de soldadura.', 'placement' => null]);
    expect(row($this, 'r5')->state)->toBe(RowState::Pending)->and(row($this, 'r11')->state)->toBe(RowState::Pending);

    // R2-compliance-02: a result A has its seat at the workstation, so a rest seat and a pause agreement do not apply: not «Cumple».
    StandingPosition::factory()->create($this->where);
    expect(row($this, 'r5')->state)->toBe(RowState::NotApplicable)->and(row($this, 'r11')->state)->toBe(RowState::NotApplicable);
    expect(RowState::NotApplicable->label())->toBe('No aplica');

    StandingPosition::factory()->withinCenter()->create($this->where);
    Seat::query()->where('use', 'rest_area')->delete();
    expect(row($this, 'r5')->state)->toBe(RowState::Missing)->and(row($this, 'r11')->state)->toBe(RowState::Missing);
});

it('waits for a seat before judging seats', function (): void {
    Seat::query()->delete();

    expect(row($this, 'r6')->state)->toBe(RowState::Pending);
});

it('labels the pending state «Sin registros»', function (): void {
    expect(RowState::Pending->label())->toBe('Sin registros');
});

// C-01: with no position registered there is nobody whose assessment or seat could be judged: never «Cumple».
it('does not call R2 and R4 met where there is no position to judge them by', function (): void {
    $empty = WorkCenter::factory()->for($this->tenant)->create();

    expect(collect(resolve(ComplianceRows::class)->for($empty->id))->whereIn('key', ['r2', 'r4'])->pluck('state')->all())->toBe([RowState::Pending, RowState::Pending]);
});

it('says R2 and R4 do not apply where the center declared nobody stands', function (): void {
    $empty = WorkCenter::factory()->for($this->tenant)->create();
    SeatingProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id, 'no_standing_positions' => true]);

    expect(collect(resolve(ComplianceRows::class)->for($empty->id))->whereIn('key', ['r2', 'r4'])->pluck('state')->all())->toBe([RowState::NotApplicable, RowState::NotApplicable]);
});

// C-03: a center without people standing, registered with its date, is asked nothing more: no regulation clause, diagnosis or Comisión.
it('says R10, R12 and R13 do not apply where the center declared nobody stands, and asks them again once it has positions', function (): void {
    $empty = WorkCenter::factory()->for($this->tenant)->create();
    SeatingProfile::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id, 'no_standing_positions' => true]);
    $states = fn (): array => collect(resolve(ComplianceRows::class)->for($empty->id))->whereIn('key', ['r10', 'r12', 'r13'])->pluck('state')->all();

    expect($states())->toBe([RowState::NotApplicable, RowState::NotApplicable, RowState::NotApplicable]);

    StandingPosition::factory()->create(['tenant_id' => $this->tenant->id, 'work_center_id' => $empty->id]);
    expect($states())->toBe([RowState::Missing, RowState::Missing, RowState::Missing]);
});
