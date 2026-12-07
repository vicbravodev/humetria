<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Actions;

use App\Actions\RecordAudit;
use App\Modules\Attendance\Data\CorrectionChange;
use App\Modules\Attendance\Enums\CorrectionStatus;
use App\Modules\Attendance\Enums\MarkMethod;
use App\Modules\Attendance\Events\CorrectionResolved;
use App\Modules\Attendance\Events\MarkCorrected;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Exceptions\OwnRecordRefused;
use App\Modules\Attendance\Models\AttendanceMark;
use App\Modules\Attendance\Models\CorrectionRequest;
use App\Modules\Attendance\Support\CorrectedSequence;
use App\Modules\Attendance\Support\DayPlace;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\MarkLock;
use App\Modules\Attendance\Support\OwnRecord;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Members;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use InvalidArgumentException;

/**
 * RH (owner or hr, a member of the company) resolves a person's requests to correct their record, each once, those of a day
 * together (criterio 5.4). Approving corrects
 * the mark to the time asked (CorrectMark) or adds the mark the person forgot as a new `correction` mark, with the
 * person's reason and who approved, in the center and zone of its day (DayPlace); either way the confirmed weeks it touches reopen (MarkCorrected). What is approved is read
 * as it ends: if it would leave the record out of order (CorrectedSequence), nothing is resolved. Rejecting needs a note. The
 * person is told once. Never one's own request (OwnRecord). To the audit trail with ids only: never the reason or the note.
 */
final readonly class ResolveCorrection
{
    public const int MIN_NOTE = 5; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private Members $members, private Roster $roster, private CorrectMark $correct, private RecordAudit $audit, private DayPlace $place, private OwnRecord $own) {}

    /**
     * Requests of one person decided at once, each approved or rejected; those not named keep waiting. All of it or nothing.
     *
     * @param  array<string, bool>  $decisions  whether each is approved, by request id
     * @return list<CorrectionRequest> in order of the time asked
     *
     * @throws CorrectionRejected
     * @throws OwnRecordRefused
     */
    public function handle(array $decisions, int $userId, ?string $note): array
    {
        if ($this->members->find($userId) === null) {
            throw new InvalidArgumentException('Only a member of the company resolves a request.');
        }

        $note = trim($note ?? '');

        if ($decisions === [] || (in_array(false, $decisions, true) && mb_strlen($note) < self::MIN_NOTE)) {
            throw new InvalidArgumentException('Something is decided, and a rejection needs a note.');
        }

        $requests = DB::transaction(function () use ($decisions, $userId, $note): array {
            $requests = $this->waiting(array_keys($decisions), $userId);
            $approved = array_values(array_filter($requests, fn (CorrectionRequest $request): bool => $decisions[$request->id]));
            $this->ensureInOrder($approved);

            // In order of time, so that each added mark finds the ones before it.
            foreach ($requests as $request) {
                $approve = $decisions[$request->id];
                $request->update([
                    'status' => $approve ? CorrectionStatus::Approved : CorrectionStatus::Rejected,
                    'resolved_by' => $userId,
                    'resolved_at' => CarbonImmutable::now()->utc(),
                    'note' => $note === '' ? null : $note,
                    'resulting_mark_id' => $approve ? $this->apply($request, $userId) : null,
                ]);
                $this->audit->handle('attendance.correction_resolved', $request, $this->ids($request, $approve));
            }

            return $requests;
        });

        foreach ($requests as $request) {
            Log::info('attendance.correction_resolved', ['request_id' => $request->id, ...$this->ids($request, $decisions[$request->id])]);
        }

        event(new CorrectionResolved($requests[0]->id, $requests[0]->employee_id, in_array(true, $decisions, true)));

        return $requests;
    }

    /**
     * The requests named, held until the end of the transaction: all of the company, of one person who is not who resolves,
     * and still waiting.
     *
     * @param  list<string>  $ids
     * @return non-empty-list<CorrectionRequest> in order of the time asked
     *
     * @throws CorrectionRejected
     * @throws OwnRecordRefused
     */
    private function waiting(array $ids, int $userId): array
    {
        $requests = array_values(CorrectionRequest::query()->lockForUpdate()->whereKey($ids)->orderBy('proposed_at')->get()->all());

        if ($requests === [] || count($requests) !== count($ids)) {
            throw (new ModelNotFoundException)->setModel(CorrectionRequest::class);
        }

        foreach ($requests as $request) {
            if ($request->employee_id !== $requests[0]->employee_id) {
                throw new CorrectionRejected('not_one_person');
            }

            if ($request->status !== CorrectionStatus::Pending) {
                throw new CorrectionRejected('already_resolved');
            }
        }

        $this->own->check($userId, $requests[0]->employee_id, 'resolve_correction');

        return $requests;
    }

    /**
     * Whether the record stays in order with everything approved made at once; the marks they correct are still there.
     *
     * @param  list<CorrectionRequest>  $approved
     *
     * @throws CorrectionRejected
     */
    private function ensureInOrder(array $approved): void
    {
        if ($approved === []) {
            return;
        }

        $employeeId = $approved[0]->employee_id;
        // The person's marks hold still while the days are checked and changed.
        MarkLock::of($employeeId);
        $named = array_values(array_filter(array_map(fn (CorrectionRequest $request): ?string => $request->mark_id, $approved)));

        if ($named !== [] && EffectiveMarks::of($employeeId)->whereKey($named)->count() !== count($named)) {
            throw new CorrectionRejected('mark_changed');
        }

        $changes = array_map(fn (CorrectionRequest $request): CorrectionChange => new CorrectionChange($request->mark_id, $request->type, $request->proposed_at), $approved);

        if (CorrectedSequence::misfit($employeeId, $changes) !== null) {
            throw new CorrectionRejected('sequence_invalid');
        }
    }

    /**
     * The mark that carries the approved request: the correction of its mark, or the mark the person forgot.
     */
    private function apply(CorrectionRequest $request, int $userId): string
    {
        if ($request->mark_id !== null) {
            return $this->correct->handle($request->mark_id, $request->proposed_at, $request->reason, $userId)->id;
        }

        $person = $this->roster->find($request->employee_id) ?? throw new InvalidArgumentException('The person is not of the company.');
        // The center the person had that day, never the one they moved to since.
        [$center, $timezone, $visit] = $this->place->of($person, $request->type, $request->proposed_at);
        $mark = AttendanceMark::query()->create([
            'tenant_id' => $request->tenant_id,
            'employee_id' => $person->id,
            'work_center_id' => $center,
            'timezone' => $timezone,
            'visit_center_id' => $visit,
            'type' => $request->type,
            'marked_at' => $request->proposed_at->utc(),
            'method' => MarkMethod::Correction,
            'corrected_by' => $userId,
            'reason' => $request->reason,
        ]);
        Log::info('attendance.mark_added', ['mark_id' => $mark->id, 'employee_id' => $person->id, 'request_id' => $request->id]);
        // In the same transaction: a confirmed week it touches reopens with it, or neither happens.
        event(new MarkCorrected($mark->id, null, $person->id));

        return $mark->id;
    }

    /**
     * @return array{approved: bool, mark_id: string|null, employee_id: string}
     */
    private function ids(CorrectionRequest $request, bool $approve): array
    {
        return ['approved' => $approve, 'mark_id' => $request->resulting_mark_id, 'employee_id' => $request->employee_id];
    }
}
