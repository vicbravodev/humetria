<?php

declare(strict_types=1);

namespace App\Modules\Seating\Support;

use App\Modules\Instruments\Data\RiskLevel;
use App\Modules\Instruments\Data\SeatPlacement;
use App\Modules\Seating\Enums\MeasureStatus;
use App\Modules\Seating\Enums\RegulationStatus;
use App\Modules\Seating\Enums\RegulationStep;
use App\Modules\Seating\Enums\RowState;
use App\Modules\Seating\Enums\SeatCondition;
use App\Modules\Seating\Enums\SeatUse;
use App\Modules\Seating\Models\PositionAssignment;
use App\Modules\Seating\Models\PreventiveMeasure;
use App\Modules\Seating\Models\RiskAssessment;
use App\Modules\Seating\Models\Seat;
use App\Modules\Seating\Models\StandingPosition;
use App\Modules\Telework\Contracts\Committee;
use Carbon\CarbonImmutable;
use Illuminate\Support\Collection;

/**
 * The thirteen requirements of a work center and where each stands: the rules of the table «Qué cuenta como cumplido» of
 * the design, one by one. They are counts of what was registered, never an «apto». A position whose nature does not allow
 * sitting (industrial, with its reason) is exempt from the seat and the pauses only (R4, R5 and R11) and counts as documented
 * in R1: its people are assessed like everyone else (criterio C-03, Quinta D).
 */
final readonly class ComplianceRows
{
    public function __construct(private Committee $committee) {}

    /** Why every requirement but R1 does not apply to a center that declared nobody works standing (criterio C-03). */
    private const string NOBODY = 'el centro declaró que nadie trabaja de pie';

    /** Why the rest seat and the pauses (R5, R11) do not apply where every position has its seat at the workstation. */
    private const string NO_AWAY = 'ningún puesto con resultado B o C';

    /**
     * @return list<ComplianceRow>
     */
    public function for(string $workCenterId): array
    {
        return $this->fromFacts(ComplianceFacts::of($workCenterId, $this->committee));
    }

    /**
     * @return list<ComplianceRow>
     */
    public function fromFacts(ComplianceFacts $facts): array
    {
        // A center that declared nobody stands and has no position is asked nothing more (criterio C-03).
        if ($this->askedNothing($facts)) {
            return [$this->r1($facts), ...array_map(fn (int $number): ComplianceRow => new ComplianceRow("r{$number}", RowState::NotApplicable, reason: self::NOBODY), range(2, 13))];
        }

        $eligible = $facts->positions->filter(fn (StandingPosition $position): bool => $position->nature_allows !== false);
        $current = $this->currentOfPeople($facts);

        return [
            $this->r1($facts),
            $this->r2($facts, $current),
            $this->r3($facts),
            $this->r4($facts, $eligible),
            $this->r5($facts, $eligible),
            $this->r6($facts),
            $this->r7($facts, $current),
            $this->r8($facts, $current),
            $this->r9($facts, $current),
            $this->r10($facts),
            $this->r11($facts, $eligible),
            $this->row('r12', $facts->hasDiagnosis ? 0 : 1),
            $this->row('r13', $facts->hasCommittee ? 0 : 1),
        ];
    }

    private function r1(ComplianceFacts $facts): ComplianceRow
    {
        if ($facts->profile === null) {
            return $this->row('r1', 1);
        }

        if ($facts->positions->isEmpty()) {
            return $this->row('r1', $facts->profile->no_standing_positions ? 0 : 1);
        }

        $held = $facts->assignments->pluck('position_id')->all();
        $empty = $facts->positions->filter(fn (StandingPosition $position): bool => $position->nature_allows !== false && ! in_array($position->id, $held, true));

        return $this->row('r1', 0, $empty->count());
    }

    /**
     * @param  array<string, RiskAssessment>  $current  by employee id
     */
    private function r2(ComplianceFacts $facts, array $current): ComplianceRow
    {
        $unassessed = $facts->assignments->filter(fn (PositionAssignment $assignment): bool => ! array_key_exists($assignment->employee_id, $current));
        $due = array_filter($current, fn (RiskAssessment $assessment): bool => $assessment->reassessment_due || ($assessment->signed_at !== null && AssessmentTerm::overdue($assessment->signed_at)));

        return $this->row('r2', $unassessed->unique('employee_id')->count(), count($due), $this->oldest($unassessed->isNotEmpty() ? $unassessed->map(fn (PositionAssignment $assignment): CarbonImmutable => $assignment->starts_on)->all() : array_map(fn (RiskAssessment $assessment): ?CarbonImmutable => $assessment->signed_at, $due)), nothingToCheck: $facts->assignments->isEmpty());
    }

    /** The center declared that nobody works standing and has no position: nothing more is asked of it (criterio C-03). */
    private function askedNothing(ComplianceFacts $facts): bool
    {
        return $facts->positions->isEmpty() && $facts->profile !== null && $facts->profile->no_standing_positions;
    }

    private function r3(ComplianceFacts $facts): ComplianceRow
    {
        $without = $facts->signed->filter(fn (RiskAssessment $assessment): bool => $assessment->recorded_in_document_id === null);

        return $this->row('r3', $without->count(), since: $this->oldest($without->map(fn (RiskAssessment $assessment): ?CarbonImmutable => $assessment->signed_at)->all()), nothingToCheck: $facts->signed->isEmpty());
    }

    /**
     * A position with result B or C has its seat apart from the workstation, so the rest seats nobody owns serve it too.
     *
     * @param  Collection<int, StandingPosition>  $eligible
     */
    private function r4(ComplianceFacts $facts, Collection $eligible): ComplianceRow
    {
        $usable = $this->usableSeats($facts);
        $shared = array_sum($facts->seats->filter(fn (Seat $seat): bool => $seat->position_id === null && $seat->use === SeatUse::RestArea && $seat->condition !== SeatCondition::OutOfService)->map(fn (Seat $seat): int => $seat->quantity)->all());
        $away = $this->awayFromWorkstation($eligible);
        $seatsOf = fn (StandingPosition $position): int => ($usable[$position->id] ?? 0) + ($away->contains('id', $position->id) ? $shared : 0);
        $none = $eligible->filter(fn (StandingPosition $position): bool => $seatsOf($position) === 0);
        $repair = $facts->seats->filter(fn (Seat $seat): bool => $seat->condition === SeatCondition::NeedsRepair)->pluck('position_id')->all();
        $warn = $eligible->filter(fn (StandingPosition $position): bool => $seatsOf($position) < $position->max_people_at_once || in_array($position->id, $repair, true));

        return $this->row('r4', $none->count(), $warn->count(), nothingToCheck: $facts->positions->isEmpty());
    }

    /**
     * @param  Collection<int, StandingPosition>  $eligible
     */
    private function r5(ComplianceFacts $facts, Collection $eligible): ComplianceRow
    {
        $rests = $facts->seats->filter(fn (Seat $seat): bool => $seat->use === SeatUse::RestArea && $seat->condition !== SeatCondition::OutOfService);
        $without = $this->awayFromWorkstation($eligible)->filter(fn (StandingPosition $position): bool => ! $rests->contains(fn (Seat $seat): bool => $seat->position_id === null || $seat->position_id === $position->id));

        return $this->row('r5', $without->count(), nothingToCheck: $this->placed($eligible)->isEmpty(), notApplicable: $this->awayFromWorkstation($eligible)->isEmpty());
    }

    private function r6(ComplianceFacts $facts): ComplianceRow
    {
        $unmarked = $facts->seats->filter(fn (Seat $seat): bool => $seat->condition !== SeatCondition::OutOfService && ! $seat->signposted && ($seat->use === SeatUse::RestArea || $seat->position_id === null));

        return $this->row('r6', $unmarked->count(), nothingToCheck: $facts->seats->isEmpty());
    }

    /**
     * @param  array<string, RiskAssessment>  $current
     */
    private function r7(ComplianceFacts $facts, array $current): ComplianceRow
    {
        $kept = $facts->measures->filter(fn (PreventiveMeasure $measure): bool => $measure->status !== MeasureStatus::Cancelled);
        $needing = array_filter($current, fn (RiskAssessment $assessment): bool => in_array($assessment->level, [RiskLevel::Medium, RiskLevel::High], true));
        $without = array_filter($needing, fn (RiskAssessment $assessment): bool => ! $kept->contains(fn (PreventiveMeasure $measure): bool => $this->answers($measure, $assessment)));
        $today = Today::date();
        $overdue = $kept->filter(fn (PreventiveMeasure $measure): bool => in_array($measure->status, [MeasureStatus::Planned, MeasureStatus::InProgress], true) && $measure->due_on !== null && $measure->due_on->toDateString() < $today);

        return $this->row(
            'r7',
            count($without),
            $overdue->count(),
            $without !== [] ? $this->oldest(array_map(fn (RiskAssessment $assessment): ?CarbonImmutable => $assessment->signed_at, $without)) : $this->oldest($overdue->map(fn (PreventiveMeasure $measure): ?CarbonImmutable => $measure->due_on)->all()),
            nothingToCheck: $facts->signed->isEmpty(),
        );
    }

    /**
     * Whether a measure that is not cancelled answers an assessment (criterio C-10): one still to be done needs its owner and
     * its due date, and one of the position registered before the day the assessment was verified counts only once done,
     * since it was not planned for what this assessment found.
     */
    private function answers(PreventiveMeasure $measure, RiskAssessment $assessment): bool
    {
        $done = $measure->status === MeasureStatus::Done;

        if (! $done && ($measure->owner_user_id === null || $measure->due_on === null)) {
            return false;
        }

        if ($measure->assessment_id === $assessment->id) {
            return true;
        }

        return $measure->position_id !== null && $measure->position_id === $assessment->position_id
            && ($done || $measure->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString() >= $this->verifiedOn($assessment));
    }

    /**
     * @param  array<string, RiskAssessment>  $current
     */
    private function r8(ComplianceFacts $facts, array $current): ComplianceRow
    {
        $unconfirmed = array_filter($current, fn (RiskAssessment $assessment): bool => ! in_array($assessment->id, $facts->acknowledged, true));

        return $this->row('r8', count($unconfirmed), since: $this->oldest(array_map(fn (RiskAssessment $assessment): ?CarbonImmutable => $assessment->signed_at, $unconfirmed)), nothingToCheck: $facts->signed->isEmpty());
    }

    /**
     * @param  array<string, RiskAssessment>  $current
     */
    private function r9(ComplianceFacts $facts, array $current): ComplianceRow
    {
        $unattended = array_filter($current, fn (RiskAssessment $assessment): bool => ($assessment->scores['discomfort'] ?? 0) === 3 && ! $this->referredSince($facts, $assessment));

        return $this->row('r9', count($unattended), since: $this->oldest(array_map(fn (RiskAssessment $assessment): ?CarbonImmutable => $assessment->signed_at, $unattended)), nothingToCheck: $facts->signed->isEmpty());
    }

    /**
     * Whether the person was referred (or found not to need it) on or after the day their current assessment was verified:
     * a referral made for older signs does not answer the ones this assessment found (Quinta J).
     */
    private function referredSince(ComplianceFacts $facts, RiskAssessment $assessment): bool
    {
        $referred = $facts->referred[$assessment->employee_id] ?? null;

        return $referred !== null && $referred->toDateString() >= $this->verifiedOn($assessment);
    }

    /** The day the assessment was verified (or, without one, signed) in Mexico City: what R7 and R9 date from. */
    private function verifiedOn(RiskAssessment $assessment): string
    {
        return ($assessment->verified_on ?? $assessment->signed_at?->setTimezone(config()->string('app.display_timezone')))?->toDateString() ?? '';
    }

    private function r10(ComplianceFacts $facts): ComplianceRow
    {
        $regulation = $facts->regulation;

        if ($regulation === null) {
            return $this->row('r10', 1);
        }

        $complete = count(array_filter($regulation->parts, fn (string $part): bool => trim($part) !== '')) >= 4;
        $step = match (true) { // @pest-mutate-ignore: TrueToFalse
            ! $complete => RegulationStep::Complete,
            $regulation->status === RegulationStatus::Draft => RegulationStep::Sign,
            $regulation->status === RegulationStatus::Signed => RegulationStep::Deposit,
            $regulation->status === RegulationStatus::Deposited => RegulationStep::Distribute,
            default => null,
        };
        $inForce = $step === RegulationStep::Distribute;

        // An incomplete draft is missing everything from the start: it has no one step to name.
        return $this->row('r10', (int) ($step !== null && ! $inForce), (int) $inForce, step: ! $complete && $regulation->status === RegulationStatus::Draft ? null : $step);
    }

    /**
     * @param  Collection<int, StandingPosition>  $eligible
     */
    private function r11(ComplianceFacts $facts, Collection $eligible): ComplianceRow
    {
        return $this->row('r11', $this->awayFromWorkstation($eligible)->filter(fn (StandingPosition $position): bool => ! in_array($position->id, $facts->agreed, true))->count(), nothingToCheck: $this->placed($eligible)->isEmpty(), notApplicable: $this->awayFromWorkstation($eligible)->isEmpty());
    }

    /**
     * The positions that already have a result of Figura 1 (A, B or C).
     *
     * @param  Collection<int, StandingPosition>  $eligible
     * @return Collection<int, StandingPosition>
     */
    private function placed(Collection $eligible): Collection
    {
        return $eligible->filter(fn (StandingPosition $position): bool => $position->placement !== null);
    }

    /**
     * The positions whose seat goes apart from the workstation (result B or C): they need a rest seat and a pause agreement.
     *
     * @param  Collection<int, StandingPosition>  $eligible
     * @return Collection<int, StandingPosition>
     */
    private function awayFromWorkstation(Collection $eligible): Collection
    {
        return $eligible->filter(fn (StandingPosition $position): bool => in_array($position->placement, [SeatPlacement::Nearby, SeatPlacement::WithinCenter], true));
    }

    /**
     * The seats in use of each position: those out of service do not count.
     *
     * @return array<string, int>
     */
    private function usableSeats(ComplianceFacts $facts): array
    {
        $usable = [];

        foreach ($facts->seats as $seat) {
            if ($seat->position_id !== null && $seat->condition !== SeatCondition::OutOfService) {
                $usable[$seat->position_id] = ($usable[$seat->position_id] ?? 0) + $seat->quantity;
            }
        }

        return $usable;
    }

    /**
     * The latest signed assessment of each person who holds a position of the center now.
     *
     * @return array<string, RiskAssessment> by employee id
     */
    private function currentOfPeople(ComplianceFacts $facts): array
    {
        $people = $facts->assignments->map(fn (PositionAssignment $assignment): string => $assignment->employee_id)->all();
        $current = [];

        foreach ($facts->signed as $assessment) {
            if (in_array($assessment->employee_id, $people, true)) {
                $current[$assessment->employee_id] = $assessment;
            }
        }

        return $current;
    }

    /**
     * A row is missing while `$missing` is above none, with a warning while `$warning` is, and met otherwise; its count is
     * what is behind its state. With `$nothingToCheck` there is nothing registered to judge it by, so it is pending: never met. With `$notApplicable` (positions are placed, none needs the requirement) it does not apply.
     */
    private function row(string $key, int $missing, int $warning = 0, ?CarbonImmutable $since = null, bool $nothingToCheck = false, bool $notApplicable = false, ?RegulationStep $step = null): ComplianceRow
    {
        return match (true) { // @pest-mutate-ignore: TrueToFalse
            $nothingToCheck => new ComplianceRow($key, RowState::Pending),
            $notApplicable => new ComplianceRow($key, RowState::NotApplicable, reason: self::NO_AWAY),
            $missing > 0 => new ComplianceRow($key, RowState::Missing, $missing, $since, step: $step),
            $warning > 0 => new ComplianceRow($key, RowState::Warning, $warning, $since, step: $step),
            default => new ComplianceRow($key, RowState::Met),
        };
    }

    /**
     * @param  array<array-key, CarbonImmutable|null>  $dates
     */
    private function oldest(array $dates): ?CarbonImmutable
    {
        $known = array_values(array_filter($dates, fn (?CarbonImmutable $date): bool => $date !== null));

        return $known === [] ? null : min($known);
    }
}
