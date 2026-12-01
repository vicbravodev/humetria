<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\RecordOfflineMark;
use App\Modules\Attendance\Data\OfflineOutcome;
use App\Modules\Attendance\Data\OfflineSubmission;
use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Requests\OfflinePunchRequest;
use App\Modules\Attendance\Http\Requests\OfflineTicketsRequest;
use App\Modules\Attendance\Support\OfflineTicket;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * What a phone does to mark without a connection (criterio 3.3.1), with no session, no cookie and no forgery check: after a
 * blackout there may be none. The credential is the ticket here (and the signature of each mark, in the delivery).
 */
final readonly class OfflineController
{
    public function __construct(private Roster $roster, private WorkerCredentials $credentials) {}

    /**
     * The delivery of the marks a phone made without a connection: each one is judged apart, in the order of the phone's own
     * number, and answered on its own (`results`). The tickets and the context come only when some signature verified, to the
     * person it named. Never cached: it answers about someone's record.
     */
    public function store(OfflinePunchRequest $request, RecordOfflineMark $record): JsonResponse
    {
        $receivedAt = CarbonImmutable::now();
        $outcomes = array_map(fn (OfflineSubmission $mark): OfflineOutcome => $record->handle($mark, $receivedAt), $request->submissions());
        $signed = array_find(array_map(fn (OfflineOutcome $outcome): ?string => $outcome->signedEmployeeId, $outcomes), fn (?string $id): bool => $id !== null);

        if ($signed !== null) {
            AttachOfflineTickets::signedBy($signed);
        }

        return response()->json(['results' => array_map(fn (OfflineOutcome $outcome): array => $outcome->toArray(), $outcomes)])->header('Cache-Control', 'no-store, private');
    }

    /**
     * A new batch of tickets for a valid ticket of the person, of any age within the horizon of a correction. A ticket is
     * inert without the signature of a mark, and a newer one only narrows the lower bound of the next, so this asks for no
     * more than the ticket. The same 404 for a ticket that does not verify, is too old, is of someone who left, or was issued before the person's access was last revoked (a revoked key renews nothing).
     */
    public function tickets(OfflineTicketsRequest $request, OfflineTicket $tickets): JsonResponse
    {
        $verified = $tickets->verify($request->ticket());
        $person = $verified === null ? null : $this->roster->find($verified['employee_id']);

        if ($verified === null || $person === null || ! $person->active
            || $verified['issued_at']->addDays(config()->integer('attendance.offline.ticket_horizon_days'))->lessThan(CarbonImmutable::now())
            || $this->credentials->validAfter($person->id)?->greaterThanOrEqualTo($verified['issued_at']) === true) {
            abort(404);
        }

        $queue = $request->queue();

        if ($queue !== null) {
            // The size and the age of the queue alone, never the person: to see queues that do not deliver.
            Log::info('attendance.offline_queue_reported', $queue);
        }

        AttachOfflineTickets::signedBy($person->id);

        return response()->json([])->header('Cache-Control', 'no-store, private');
    }
}
