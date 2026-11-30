<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Enums\MarkType;
use App\Modules\Attendance\Events\MarkCorrected;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Jobs\SendMarkCorrected;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Support\CorrectedSequence;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Organization\Contracts\Roster;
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
 * by RH with its note, at a local time of the zone where the day it closes started (else the person's center's), the weeks it touches reopen and the audit trail keeps who.
 * Never one to come (`future_time`) nor one that leaves the day out of order (`sequence_invalid`).
 */
final readonly class AddMarkDirectly
{
    public function __construct(private CurrentTenant $tenant, private Members $members, private Roster $roster, private Timezones $timezones, private RecordAudit $audit) {}

    /**
     * @param  string  $local  the local time, Y-m-d H:i, in the zone of the person's center
     *
     * @throws CorrectionRejected
     */
    public function handle(string $employeeId, MarkType $type, string $local, string $note, int $userId): AttendanceMark
    {
        $person = $this->roster->find($employeeId);
        $note = trim($note);

        if ($this->members->find($userId) === null || $person === null || mb_strlen($note) < CorrectMarkDirectly::MIN_NOTE) {
            throw new InvalidArgumentException('Only a member adds a mark of a person of the company, with a note.');
        }

        $timezone = $this->zoneOf($person->id, $local, $this->timezones->forCenter($person->workCenterId));
        $at = CarbonImmutable::createFromFormat('!Y-m-d H:i', $local, $timezone) ?: throw new InvalidArgumentException('A local time is Y-m-d H:i.');

        if ($at->isFuture()) {
            throw new CorrectionRejected('future_time');
        }

        $mark = DB::transaction(function () use ($person, $type, $at, $timezone, $note, $userId): AttendanceMark {
            // The person's marks hold still while the day is checked and changed.
            MarkLock::of($person->id);

            if (! CorrectedSequence::follows($person->id, null, $type, $at)) {
                throw new CorrectionRejected('sequence_invalid');
            }

            $mark = AttendanceMark::query()->create([
                'tenant_id' => $this->tenant->id(),
                'employee_id' => $person->id,
                'work_center_id' => $person->workCenterId,
                'timezone' => $timezone,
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
     * The zone the time is read in: that of the day it falls in, the zone its last start was taken (the report shows the day
     * at that hour: a trip to Tijuana), else the person's center's. The start is looked for a few hours past the time read in
     * the center's zone, wider than any gap between the zones of the country.
     */
    private function zoneOf(string $employeeId, string $local, string $centerZone): string
    {
        $guess = CarbonImmutable::createFromFormat('!Y-m-d H:i', $local, $centerZone) ?: throw new InvalidArgumentException('A local time is Y-m-d H:i.');
        $zone = EffectiveMarks::of($employeeId)->where('type', MarkType::Start)->where('marked_at', '<=', $guess->addHours(3)->utc())
            ->latest('marked_at')->value('timezone');

        return is_string($zone) ? $zone : $centerZone;
    }
}
