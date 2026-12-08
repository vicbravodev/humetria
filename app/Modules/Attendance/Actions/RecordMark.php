<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Modules\Attendance\Data\MarkContext;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Exceptions\InvalidMarkSequence;
use App\Modules\Attendance\Exceptions\MarkRejected;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\AgreementStatus;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Attendance\Support\MarkSequence;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * Records a mark of an active person at the server's time (criterio 3.3), only if it follows their last one: a start only
 * with no day open, a break or an end only with the day open, a break end only during a break. A start after an end opens
 * a new segment. Never of a person who has not accepted the company's current agreement (criterio 5.1).
 */
final readonly class RecordMark
{
    public function __construct(private CurrentTenant $tenant, private Roster $roster, private AgreementStatus $agreements, private Timezones $timezones) {}

    /** @throws MarkRejected `agreement_not_accepted` */
    public function handle(string $employeeId, MarkType $type, MarkContext $context): AttendanceMark
    {
        $person = $this->roster->find($employeeId);
        if ($person === null || ! $person->active) {
            throw new InvalidArgumentException('Only an active person of the company marks.');
        }

        if (! $this->agreements->accepted($person->id)) {
            throw new MarkRejected('agreement_not_accepted');
        }

        $mark = DB::transaction(function () use ($person, $type, $context): AttendanceMark {
            // Two taps at once must not both pass the check.
            MarkLock::of($person->id);
            $this->ensureFollows($person->id, $type);

            return AttendanceMark::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $person->id,
                'work_center_id' => $person->workCenterId,
                'type' => $type,
                'marked_at' => now(),
                'method' => $context->method,
                'zone_id' => $context->zoneId,
                'latitude' => $context->latitude,
                'longitude' => $context->longitude,
                'accuracy_m' => $context->accuracy,
                'distance_m' => $context->distance,
                'credential_id' => $context->credentialId,
                'badge_id' => $context->badgeId,
                'kiosk_id' => $context->kioskId,
                // The zone of where it was taken: the other center's on a trip, the person's own otherwise; a visit to a center
                // enabled for them is read in their own, as all their days (criterio 2.6).
                'timezone' => $this->timezones->forCenter($context->awayCenterId ?? $person->workCenterId),
                'away_center_id' => $context->awayCenterId,
                'visit_center_id' => $context->visitCenterId,
                'return_reason' => $context->returnReason,
            ]);
        });

        Log::info('attendance.mark_recorded', ['mark_id' => $mark->id, 'employee_id' => $person->id, 'type' => $type->value, 'method' => $context->method->value]);

        return $mark;
    }

    private function ensureFollows(string $employeeId, MarkType $type): void
    {
        $last = EffectiveMarks::of($employeeId)->latest('marked_at')->first(['type'])?->type;
        $openedAt = $last === null || $last === MarkType::End ? null : EffectiveMarks::of($employeeId)->where('type', MarkType::Start)->latest('marked_at')->first(['marked_at'])?->marked_at;
        $allowed = MarkSequence::allowed($last, $openedAt, CarbonImmutable::now());
        if (in_array($type, $allowed, true)) {
            return;
        }

        // Only why it does not follow is left to tell.
        $reason = match ($type) {
            MarkType::Start => 'day_already_open',
            // A day whose end was forgotten is not open any more: only a new start follows it.
            MarkType::BreakStart => in_array(MarkType::BreakEnd, $allowed, true) ? 'already_on_break' : 'day_not_open',
            MarkType::BreakEnd => 'not_on_break',
            MarkType::End => 'day_not_open',
        };

        throw new InvalidMarkSequence($reason);
    }
}
