<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Actions\RequestCorrection;
use App\Modules\Attendance\Exceptions\CorrectionRejected;
use App\Modules\Attendance\Http\Requests\AppCorrectionRequest;
use App\Modules\Attendance\Support\EffectiveMarks;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * The person asks RH to correct their record from the app (criterio 5.4; contract docs/api/jornada.md §2), with the rules of the
 * portal's (CorrectionRequestController): each request is signed by the phone of the session over a challenge given to it for
 * corrections (`correction:`), and RequestCorrection keeps it with that key. A mark that is not the person's is a 404. The
 * answer is the person's week with their request in it.
 */
final readonly class AppCorrectionController
{
    private const string PURPOSE = 'correction';

    public function __construct(private WorkerApp $app, private Roster $roster, private Timezones $timezones) {}

    public function challenge(): JsonResponse
    {
        $challenge = $this->app->challenge(self::PURPOSE);

        return self::json(['challenge' => $challenge['challenge'], 'challengeExpiresAt' => $challenge['expiresAt']->toIso8601ZuluString()]);
    }

    public function store(AppCorrectionRequest $request, RequestCorrection $ask): JsonResponse
    {
        $signer = $this->app->current() ?? throw new LogicException('This route takes no session of the app.');
        $person = $this->roster->find($signer->employeeId) ?? abort(404);
        $verified = $this->app->verify(self::PURPOSE, $request->string('challenge')->toString(), $request->string('signature')->toString());

        if ($verified !== 'signed') {
            Log::warning('attendance.correction_unverified', ['employee_id' => $person->id, 'key_id' => $signer->credentialId, 'reason' => $verified, 'via' => 'app']);

            return self::json(['code' => $verified], 422);
        }

        $timezone = $this->timezones->forCenter($person->workCenterId);
        $ids = $request->markIds();
        $changes = $request->changes($ids === [] ? [] : EffectiveMarks::of($person->id)->whereKey($ids)->pluck('timezone', 'id')->all(), $timezone);

        try {
            $ask->handle($person->id, $changes, $request->reason(), $signer->credentialId);
        } catch (CorrectionRejected $rejected) {
            abort_if($rejected->reason === 'mark_not_found', 404);

            return self::json(['code' => 'correction_rejected', 'reason' => $rejected->reason], 422);
        }

        $start = $request->start();
        $week = $start === null ? WeekPeriod::containing($changes[0]->at, $timezone) : WeekPeriod::ofDate($start, $timezone);

        return self::json(['week' => PersonWeek::forApp($person->id, $person->name, $week)], 201);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
