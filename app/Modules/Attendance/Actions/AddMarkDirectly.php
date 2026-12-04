<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Events\MarkCorrected;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\CorrectedSequence;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\Organization\Contracts\Placements;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Members;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * RH adds a mark a person forgot, with no request first (criterio 5.4; ASI-M6): the end of a day left open, above all the last
 * one of a person who left and can no longer ask. As an approved request that adds a mark does (ResolveCorrection): a new mark
 * by RH with its note, at a local time of the zone where the day it closes started (else that of the center they had that day), the weeks it touches reopen and the audit trail keeps who.
 * Never one to come (`future_time`) nor one that leaves the day out of order (`sequence_invalid`), nor one of one's own (OwnRecord).
 */
final readonly class AddMarkDirectly
{
    public function __construct(private CurrentTenant $tenant, private Members $members, private Roster $roster, private Timezones $timezones, private Placements $placements, private RecordAudit $audit, private OwnRecord $own) {}

    /**
     * @param  string  $local  the local time, Y-m-d H:i, in the zone of the center the person had that day
     *
     * @throws CorrectionRejected
     * @throws OwnRecordRefused
     */
    public function handle(string $employeeId, MarkType $type, string $local, string $note, int $userId): AttendanceMark
    {
        $person = $this->roster->find($employeeId);
        $note = trim($note);

        if ($this->members->find($userId) === null || $person === null || mb_strlen($note) < CorrectMarkDirectly::MIN_NOTE) {
            throw new InvalidArgumentException('Only a member adds a mark of a person of the company, with a note.');
        }

        // Read in the zone of the center they have now only to find the day; its own center and zone come from it.
        $guess = CarbonImmutable::createFromFormat('!Y-m-d H:i', $local, $this->timezones->forCenter($person->workCenterId)) ?: throw new InvalidArgumentException('A local time is Y-m-d H:i.');
        $center = $this->centerOf($person, $type, $local, $guess);
        $timezone = $this->zoneOf($person->id, $center, $local);
        // A mark that closes a day started on a visit (criterio 5.4) is of that visit too.
        $visit = $type === MarkType::Start ? null : $this->lastStart($person->id, $local)?->visit_center_id;
        $at = CarbonImmutable::createFromFormat('!Y-m-d H:i', $local, $timezone) ?: throw new InvalidArgumentException('A local time is Y-m-d H:i.');

        if ($at->isFuture()) {
            throw new CorrectionRejected('future_time');
        }

        $mark = DB::transaction(function () use ($person, $center, $visit, $type, $at, $timezone, $note, $userId): AttendanceMark {
            // The person's marks hold still while the day is checked and changed.
            MarkLock::of($person->id);
            $this->own->check($userId, $person->id, 'add_mark');

            if (! CorrectedSequence::follows($person->id, null, $type, $at)) {
                throw new CorrectionRejected('sequence_invalid');
            }

            $mark = AttendanceMark::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $person->id,
                'work_center_id' => $center,
                'timezone' => $timezone,
                'visit_center_id' => $visit,
                'type' => $type,
                'marked_at' => $at->utc(),
                'method' => MarkMethod::Correction,
                'corrected_by' => $userId,
                'reason' => $note,
            ]);
            $this->audit->handle('attendance.mark_added', $mark, ['employee_id' => $person->id]);
            // In the same transaction: a confirmed week it touches reopens with it, or neither happens.
            event(new MarkCorrected($mark->id, null, $person->id));

            return $mark;
        });

        Log::info('attendance.mark_added_directly', ['mark_id' => $mark->id, 'employee_id' => $person->id]);
        // The person reads what RH added, as with a correction (the job tells nobody who left).
        SendMarkCorrected::dispatch($mark->tenant_id, $mark->id);

        return $mark;
    }

    /**
     * The work center the person had on the day of the mark, not the one they have now: that of the day it closes; else, for a day
     * with nothing to close, that of the marks around it when they agree, and then where Organization says they worked.
     */
    private function centerOf(RosterEntry $person, MarkType $type, string $local, CarbonImmutable $guess): string
    {
        $closes = $type === MarkType::Start ? null : $this->lastStart($person->id, $local)?->work_center_id;

        if ($closes !== null) {
            return $closes;
        }

        $previous = EffectiveMarks::of($person->id)->where('marked_at', '<=', $guess->utc())->latest('marked_at')->first(['work_center_id'])?->work_center_id;
        $next = EffectiveMarks::of($person->id)->where('marked_at', '>', $guess->utc())->oldest('marked_at')->first(['work_center_id'])?->work_center_id;

        return $previous !== null && $previous === $next ? $previous : ($this->placements->centerOn($person->id, $guess) ?? $person->workCenterId);
    }

    /**
     * The zone the time is read in: that of the day it falls in, the zone its last start was taken (the report shows the day
     * at that hour: a trip to Tijuana), else the center's. A start of another center the person had says nothing of this one.
     */
    private function zoneOf(string $employeeId, string $centerId, string $local): string
    {
        $start = $this->lastStart($employeeId, $local);

        return $start !== null && $start->work_center_id === $centerId ? $start->timezone : $this->timezones->forCenter($centerId);
    }

    /** The last start before the time, read in the zone of each start: never the one of a day that began after it. */
    private function lastStart(string $employeeId, string $local): ?AttendanceMark
    {
        return EffectiveMarks::of($employeeId)->where('type', MarkType::Start)
            ->whereRaw('attendance_marks.marked_at <= (?::timestamp at time zone attendance_marks.timezone)', [$local])
            ->latest('marked_at')->first();
    }
}
