<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Enums\OutOfZoneRule;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Models\AttendanceCenterMode;
use App\Modules\Attendance\Models\AttendancePolicy;
use App\Modules\Attendance\Models\AttendanceSchedule;
use App\Modules\Attendance\Models\AttendanceZone;
use App\Modules\Organization\Data\RosterEntry;
use Carbon\CarbonImmutable;

/**
 * How a mark is taken under the company's policy (criterios 4.2 to 4.4 and 5.3), or why not. Pure: the QR is verified and
 * the zones are read by whoever calls.
 *
 * - Remote work (a schedule in `remote`; no schedule is on site): `Remote`, no geofence, and no position is kept.
 * - A field center (CenterMode::Field), for everyone else there: no zone nor screen is needed and the position is kept
 *   wherever it was taken. A QR that does not verify is `qr_invalid`; a position within the policy's accuracy is `Field`
 *   (strong: complete for its mode); with a less accurate one, a valid QR is `Qr`, and otherwise `FieldUnlocated` (medium),
 *   keeping the inaccurate position. Without any position it is `no_location`: the field frees the place, never the location
 *   (Victor, 2026-12-10).
 * - Trusted staff, when the policy lets them use the browser, with no QR: `TrustedBrowser`, never blocked by a zone, but
 *   with their position kept and read against the zones (`no_location` without one; Victor, 2026-12-10). With a QR (they
 *   are at the center) the on-site rules give stronger evidence.
 * - On site, in this order: a QR that does not verify is `qr_invalid`; no QR where it is required for that type of mark (or where the center has
 *   no zones, as then nothing else proves where) is `qr_required`, except a center with neither a zone nor an active screen: nothing
 *   can mark there yet, so `center_not_ready` (RH must set it up; the person is not told to scan a screen that does not exist); a center without zones marks with the QR alone. Then no
 *   location is `no_location`, with zones or without, whatever the policy and the QR (Victor, 2026-12-10). With zones: under
 *   `Block` a reading less accurate than the policy's maximum is `accuracy_too_low` (checked first: an inaccurate reading
 *   cannot tell inside from out) and one outside every zone is `outside_zone`; under `AllowAndFlag` either is taken with
 *   no zone (flagged). Inside and accurate is `QrAndGeofence`, or `Geofence` without a QR.
 */
final class MarkPolicyCheck
{
    /**
     * @param  ?bool  $qrValid  null when no QR was scanned
     * @param  array<array-key, AttendanceZone>  $zones  the zones of the person's current work center
     * @param  ?Position  $position  null when the device gave no location
     * @param  int  $screens  the center's QR screens in use
     * @param  bool  $field  whether the center marks in the field
     * @param  MarkType  $type  what is being marked: the QR is required by type (criterios 4.2.1)
     *
     * @throws MarkRejected
     */
    public static function decide(?AttendanceSchedule $schedule, AttendancePolicy $policy, bool $trusted, ?bool $qrValid, array $zones, ?Position $position, string $credentialId, int $screens, bool $field = false, MarkType $type = MarkType::Start): MarkContext
    {
        if ($schedule?->work_mode === WorkMode::Remote) {
            return new MarkContext(MarkMethod::Remote, null, null, null, null, null, $credentialId);
        }

        if ($field) {
            return self::field($policy, $qrValid, $position, $credentialId);
        }

        if ($trusted && $policy->trusted_may_use_browser && $qrValid === null) {
            return self::trustedBrowser($policy, $zones, $position, $credentialId);
        }

        if ($qrValid === false) {
            throw new MarkRejected('qr_invalid');
        }

        if ($qrValid === null && $zones === [] && $screens === 0) {
            throw new MarkRejected('center_not_ready');
        }

        if ($qrValid === null && (self::requiresQr($policy, $type) || $zones === [])) {
            throw new MarkRejected('qr_required');
        }

        if ($position === null) {
            throw new MarkRejected('no_location');
        }

        $allowOut = $policy->out_of_zone === OutOfZoneRule::AllowAndFlag;

        if ($zones === []) {
            return new MarkContext(MarkMethod::Qr, null, $position->latitude, $position->longitude, $position->accuracyM, null, $credentialId);
        }

        $reading = Geofence::evaluate($zones, $position->latitude, $position->longitude, $position->accuracyM, $policy->max_accuracy_m);
        $inZone = $reading->inside && $reading->accuracyOk;

        if (! $inZone && ! $allowOut) {
            throw new MarkRejected($reading->accuracyOk ? 'outside_zone' : 'accuracy_too_low');
        }

        $method = match (true) { // @pest-mutate-ignore: TrueToFalse
            $inZone && $qrValid === true => MarkMethod::QrAndGeofence,
            $qrValid === true => MarkMethod::Qr,
            default => MarkMethod::Geofence,
        };

        return new MarkContext($method, $inZone ? $reading->zoneId : null, $position->latitude, $position->longitude, $position->accuracyM, $reading->distanceM, $credentialId);
    }

    /**
     * A code of another center of the company, valid now (a trip; design of time zones §3.9, hallazgo 26): where the policy of
     * the person's own center (criterio 4.1: leaving it is being out of its zones) allows and flags, the mark is taken with that center, by the code, with no zone and the position kept as it came; it
     * is «fuera de su centro», read at that center's hour and never a lateness. Where the policy blocks, `qr_other_center`; with no position, `no_location`.
     * Someone working remotely marks as always.
     *
     * @throws MarkRejected
     */
    public static function away(?AttendanceSchedule $schedule, AttendancePolicy $policy, string $centerId, ?Position $position, string $credentialId): MarkContext
    {
        if ($schedule?->work_mode === WorkMode::Remote) {
            return new MarkContext(MarkMethod::Remote, null, null, null, null, null, $credentialId);
        }

        if ($policy->out_of_zone !== OutOfZoneRule::AllowAndFlag) {
            throw new MarkRejected('qr_other_center');
        }

        if ($position === null) {
            throw new MarkRejected('no_location');
        }

        return new MarkContext(MarkMethod::Qr, null, $position->latitude, $position->longitude, $position->accuracyM, null, $credentialId, $centerId);
    }

    /**
     * The types of mark that ask a known person for the QR today, at their center's clock and by its rules (criterio 4.1): the
     * page of Marcar offers the reader for them, and the phone keeps them to do the same without a connection.
     *
     * @return list<MarkType>
     */
    public static function qrTypesOf(RosterEntry $person, string $timezone): array
    {
        return self::qrTypes(
            ScheduleTimeline::of([$person->id])->on($person->id, CarbonImmutable::now($timezone)),
            CenterPolicy::for($person->workCenterId),
            $person->trusted,
            AttendanceZone::query()->where('work_center_id', $person->workCenterId)->get()->all(),
            AttendanceCenterMode::isField($person->workCenterId),
        );
    }

    /**
     * The types of mark that ask for the QR of a person on site, in the order of a day (criterios 4.2.1), so the page offers
     * the reader only where it is needed. A center without zones asks it for all of them; remote work, a field center and
     * trusted staff using the browser ask for none.
     *
     * @param  array<array-key, AttendanceZone>  $zones
     * @return list<MarkType>
     */
    public static function qrTypes(?AttendanceSchedule $schedule, AttendancePolicy $policy, bool $trusted, array $zones, bool $field): array
    {
        if ($schedule?->work_mode === WorkMode::Remote || $field || ($trusted && $policy->trusted_may_use_browser)) {
            return [];
        }

        return $zones === [] ? self::allTypes() : self::policyTypes($policy);
    }

    /**
     * The types of mark the company's policy asks the QR for, taking that the center has zones: all there is to say of a person who
     * is not known yet (a center without zones asks for every type, which the server says when marking).
     *
     * @return list<MarkType>
     */
    public static function policyTypes(AttendancePolicy $policy): array
    {
        return array_values(array_filter(self::allTypes(), fn (MarkType $type): bool => self::requiresQr($policy, $type)));
    }

    /** @return list<MarkType> the marks of a day, in order */
    private static function allTypes(): array
    {
        return [MarkType::Start, MarkType::BreakStart, MarkType::BreakEnd, MarkType::End];
    }

    /** Whether the policy makes the QR obligatory for this type of mark: the start and the end, or a break (criterios 4.2.1). */
    private static function requiresQr(AttendancePolicy $policy, MarkType $type): bool
    {
        return match ($type) {
            MarkType::Start, MarkType::End => $policy->require_qr_onsite,
            MarkType::BreakStart, MarkType::BreakEnd => $policy->require_qr_breaks,
        };
    }

    /**
     * Trusted staff by the browser: no zone blocks them, but the position is asked and kept, with the zone it fell in and how far,
     * for the panel (Victor, 2026-12-10).
     *
     * @param  array<array-key, AttendanceZone>  $zones
     *
     * @throws MarkRejected
     */
    private static function trustedBrowser(AttendancePolicy $policy, array $zones, ?Position $position, string $credentialId): MarkContext
    {
        if ($position === null) {
            throw new MarkRejected('no_location');
        }

        $reading = $zones === [] ? null : Geofence::evaluate($zones, $position->latitude, $position->longitude, $position->accuracyM, $policy->max_accuracy_m);
        $zoneId = $reading !== null && $reading->inside && $reading->accuracyOk ? $reading->zoneId : null;

        return new MarkContext(MarkMethod::TrustedBrowser, $zoneId, $position->latitude, $position->longitude, $position->accuracyM, $reading?->distanceM, $credentialId);
    }

    /** @throws MarkRejected */
    private static function field(AttendancePolicy $policy, ?bool $qrValid, ?Position $position, string $credentialId): MarkContext
    {
        if ($qrValid === false) {
            throw new MarkRejected('qr_invalid');
        }

        if ($position === null) {
            throw new MarkRejected('no_location');
        }

        $method = match (true) { // @pest-mutate-ignore: TrueToFalse
            $position->accuracyM <= $policy->max_accuracy_m => MarkMethod::Field,
            $qrValid === true => MarkMethod::Qr,
            default => MarkMethod::FieldUnlocated,
        };

        return new MarkContext($method, null, $position->latitude, $position->longitude, $position->accuracyM, null, $credentialId);
    }
}
