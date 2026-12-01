<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\RequestCorrection;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Http\Middleware\AttachOfflineTickets;
use App\Modules\Attendance\Http\Requests\AskCorrectionRequest;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerSignatures;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Context;
use Illuminate\Support\Facades\Log;

/**
 * A person asks RH to correct their record from their linked device, with no account (criterio 5.4): from «Mi semana» (a
 * mark that is wrong, a mark missing in a day) or from Marcar when a mark was refused. Each request takes a signature of
 * its own, of a challenge given for corrections to this browser's session; the signature alone names the person. A
 * signature that does not verify, of a revoked device, of a person who left or of another company, and a mark that is not
 * one of the person's, get the same 404. The answer is the person's week with their requests in it.
 */
final readonly class CorrectionRequestController
{
    public function __construct(private Roster $roster, private CurrentTenant $tenant, private Timezones $timezones) {}

    public function options(Request $request, WorkerSignatures $signatures): JsonResponse
    {
        return response()->json($signatures->options(self::context($request)))->header('Cache-Control', 'no-store, private');
    }

    public function store(AskCorrectionRequest $request, WorkerSignatures $signatures, RequestCorrection $ask, string $tenant): JsonResponse
    {
        $signed = $signatures->verify(self::context($request), $request->credential());

        if ($signed === null) {
            // Ids only: never the credential, the address or the body.
            Log::warning('attendance.correction_unverified', ['tenant_id' => $this->tenant->id(), 'request_id' => Context::get('request_id')]);
            abort(404);
        }

        $person = $this->roster->find($signed->employeeId) ?? abort(404);
        AttachOfflineTickets::signedBy($person->id);
        $timezone = $this->timezones->forCenter($person->workCenterId);
        // The time asked is the hour the form showed: the zone where the mark was taken, or the center's for a mark added.
        $markZone = $request->markId() === null ? null : EffectiveMarks::of($person->id)->whereKey($request->markId())->value('timezone');
        $proposedAt = $request->proposedAt(is_string($markZone) ? $markZone : $timezone);

        try {
            $ask->handle($person->id, $request->markId(), $request->type(), $proposedAt, $request->reason(), $signed->credentialId);
        } catch (CorrectionRejected $rejected) {
            abort_if($rejected->reason === 'mark_not_found', 404);

            return response()->json(['reason' => $rejected->reason], 422)->header('Cache-Control', 'no-store, private');
        }

        $start = $request->start();
        $week = $start === null ? WeekPeriod::containing($proposedAt, $timezone) : WeekPeriod::ofDate($start, $timezone);

        return response()->json(PersonWeek::of($person->id, $person->name, $week, $tenant))->header('Cache-Control', 'no-store, private');
    }

    /** The challenges of corrections are apart from those to mark and to read the week. */
    private static function context(Request $request): string
    {
        return 'correction:'.$request->session()->getId();
    }
}
