<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Attendance\Models\KioskDevice;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;

/**
 * How a mark of a person who signed is taken, the same from the browser (MarkController) and from the app
 * (AppMarkController): the code read and the position decide the center (their own, one enabled for them, or another of the
 * company on a trip), and the policy of that center decides how the mark is taken (criterios 4.1 to 4.4). The agreement and
 * the sequence are judged by the caller and RecordMark.
 */
final readonly class MarkTaking
{
    public function __construct(private CurrentTenant $tenant, private WorkCenters $workCenters) {}

    /**
     * Where the person stands: `$scan` is the center of `$qr` when the browser already checked it on opening the page.
     */
    public function scene(RosterEntry $person, ?string $qr, ?WorkCenterSummary $scan, ?Position $position): MarkScene
    {
        $now = CarbonImmutable::now();
        $qrValid = $qr === null ? null : ($scan !== null ? $scan->id === $person->workCenterId : QrToken::verify($qr, $this->tenant->id(), $person->workCenterId, $now));
        // A code that is not of the person's center may be of another one of the company: a trip, not a lie (hallazgo 26).
        $other = $qr !== null && ! $qrValid ? $scan ?? $this->centerOf($qr, $person->workCenterId, $now) : null;
        $zones = AttendanceZone::query()->where('work_center_id', $person->workCenterId)->get()->all();
        // A center enabled for the person (criterio 4.2): by its code, or with no code by its zones, the base's first.
        $visits = PersonCenters::of($person->id, $person->workCenterId);
        $visit = $other !== null ? (in_array($other->id, $visits, true) ? $other->id : null) : ($qr === null ? self::visitedZone($visits, $zones, $position) : null);
        $expired = $qr !== null && $qrValid === false && QrToken::expired($qr, $this->tenant->id(), $person->workCenterId, $now);

        return new MarkScene($qrValid, $expired, $visit === null ? $other : null, $visit, $zones);
    }

    /**
     * How the policy takes the mark where the person stands.
     *
     * @throws MarkRejected
     */
    public function context(RosterEntry $person, MarkScene $scene, ?AttendanceSchedule $schedule, ?Position $position, string $credentialId, MarkType $type): MarkContext
    {
        return match (true) {
            $scene->away !== null => MarkPolicyCheck::away($schedule, CenterPolicy::for($person->workCenterId), $scene->away->id, $position, $credentialId),
            $scene->visit !== null => self::visiting($scene->visit, $this->decide($person, $scene->visit, $schedule, $scene->qrValid === null ? null : true, false, AttendanceZone::query()->where('work_center_id', $scene->visit)->get()->all(), $position, $credentialId, $type)),
            default => $this->decide($person, $person->workCenterId, $schedule, $scene->qrValid, $scene->qrExpired, $scene->zones, $position, $credentialId, $type),
        };
    }

    /**
     * For the screen now and the panel later: a mark in a field center (the person is not told: it is their mode), a center with
     * no zones, a mark taken with no position, or outside every zone; at another center or a visit, which.
     */
    public static function flag(MarkContext $context, MarkScene $scene): ?string
    {
        $onsite = in_array($context->method, [MarkMethod::QrAndGeofence, MarkMethod::Qr, MarkMethod::Geofence], true);

        return match (true) {
            // Taken at another center of the company: flagged «fuera de su centro», never a lateness.
            $context->awayCenterId !== null => 'away_center',
            // At a center enabled for the person: «De visita», information only (criterio 4.2).
            $context->visitCenterId !== null => 'visit',
            in_array($context->method, [MarkMethod::Field, MarkMethod::FieldUnlocated], true) => 'field',
            ! $onsite => null,
            $scene->zones === [] => 'center_without_zones',
            $context->latitude === null => 'no_location',
            $context->zoneId === null => 'outside_zone',
            default => null,
        };
    }

    /** The center of the company in use, other than `$except`, whose code this is now; null for none. */
    public function centerOf(string $qr, ?string $except, CarbonImmutable $now): ?WorkCenterSummary
    {
        // ponytail: two HMACs per center of the company; fine for hundreds of centers, an index of codes past that.
        return array_find(
            $this->workCenters->all(),
            fn (WorkCenterSummary $center): bool => ! $center->archived && $center->id !== $except && QrToken::verify($qr, $this->tenant->id(), $center->id, $now),
        );
    }

    /**
     * How the policy takes the mark at `$centerId`, the person's own or one enabled for them, by its rules, zones, screens and
     * mode (criterios 4.1 and 4.2); a code of it that no longer counts is told apart.
     *
     * @param  array<array-key, AttendanceZone>  $zones  the zones of `$centerId`
     *
     * @throws MarkRejected
     */
    private function decide(RosterEntry $person, string $centerId, ?AttendanceSchedule $schedule, ?bool $qrValid, bool $expired, array $zones, ?Position $position, string $credentialId, MarkType $type): MarkContext
    {
        try {
            return MarkPolicyCheck::decide(
                $schedule,
                CenterPolicy::for($centerId),
                $person->trusted,
                $qrValid,
                $zones,
                $position,
                $credentialId,
                KioskDevice::inUseIn($centerId),
                AttendanceCenterMode::isField($centerId),
                $type,
            );
        } catch (MarkRejected $rejected) {
            throw $rejected->reason === 'qr_invalid' && $expired ? new MarkRejected('qr_expired') : $rejected;
        }
    }

    /**
     * A mark taken at `$centerId`, enabled for the person, is «De visita» there when it was taken on site or in the field; remote
     * work and trusted staff by the browser are where they always are.
     */
    private static function visiting(string $centerId, MarkContext $context): MarkContext
    {
        if (in_array($context->method, [MarkMethod::Remote, MarkMethod::TrustedBrowser], true)) {
            return $context;
        }

        return new MarkContext($context->method, $context->zoneId, $context->latitude, $context->longitude, $context->accuracy, $context->distance, $context->credentialId, visitCenterId: $centerId);
    }

    /**
     * With no code, the first center enabled for the person whose zones hold the position, accurately enough (criterio 4.2);
     * none while the base's own zones hold it, or with no position.
     *
     * @param  list<string>  $centerIds  the centers enabled for the person, in RH's order
     * @param  array<array-key, AttendanceZone>  $baseZones
     */
    private static function visitedZone(array $centerIds, array $baseZones, ?Position $position): ?string
    {
        if ($position === null || $centerIds === []) {
            return null;
        }

        $accuracy = CompanyPolicy::current()->max_accuracy_m;

        if (self::holds($baseZones, $position, $accuracy)) {
            return null;
        }

        $zones = AttendanceZone::query()->whereIn('work_center_id', $centerIds)->get()->groupBy('work_center_id');

        return array_find($centerIds, fn (string $id): bool => self::holds($zones->get($id)?->all() ?? [], $position, $accuracy));
    }

    /** @param  array<array-key, AttendanceZone>  $zones */
    private static function holds(array $zones, Position $position, int $accuracy): bool
    {
        if ($zones === []) {
            return false;
        }

        $reading = Geofence::evaluate($zones, $position->latitude, $position->longitude, $position->accuracyM, $accuracy);

        return $reading->inside && $reading->accuracyOk;
    }
}
