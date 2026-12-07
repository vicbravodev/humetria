<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Controllers;

use App\Modules\Attendance\Http\Requests\AppWeekAnswerRequest;
use App\Modules\Attendance\Http\Requests\AppWeekRequest;
use App\Modules\Attendance\Support\PersonWeek;
use App\Modules\Attendance\Support\WeekPeriod;
use App\Modules\Attendance\Support\WeekSignableSource;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Signatures\Contracts\DocumentSignatures;
use App\Modules\Signatures\Data\SignableDocument;
use App\Modules\Signatures\Data\Signer;
use App\Modules\Tenancy\Contracts\Timezones;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Carbon\CarbonImmutable;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;
use LogicException;

/**
 * «Mi semana» from the app (criterios 5.2 and 8.1; contract docs/api/jornada.md §1), with the rules of the portal's
 * (WeekController): the session reads the person's weeks, and each confirmation and each dispute leaves its acta, begun for the
 * person of the session with the digest of the week they read and completed with the phone's signature of its hash (`sign:`),
 * as the agreement. A week that changed, or that may not be answered that way, is refused with the reasons of the portal; a
 * confirmation given before gives the week back.
 */
final readonly class AppWeekController
{
    public function __construct(private WorkerApp $app, private Roster $roster, private Timezones $timezones) {}

    public function show(AppWeekRequest $request): JsonResponse
    {
        [$person, $week] = $this->weekOf($request->start());

        return self::json(PersonWeek::forApp($person->id, $person->name, $week));
    }

    public function challenge(AppWeekAnswerRequest $request, WeekSignableSource $source, DocumentSignatures $signatures, string $tenant, string $start): JsonResponse
    {
        [$person, $week] = $this->weekOf(self::date($start));
        $monday = $week->start()->toDateString();
        $answer = $request->answer();
        $document = $source->find(WeekSignableSource::KIND, $monday, Signer::person($person->id), $answer);

        if ($document === null) {
            return $this->refused($source->refusalOf($person->id, $monday, $answer) ?? abort(404), $person, $week, 200);
        }

        $pending = $signatures->beginWithAppPhone($document, $person->id, null);

        return self::json([
            'pending' => $pending->id,
            'challenge' => $pending->options['challenge'],
            'challengeExpiresAt' => CarbonImmutable::now()->addSeconds(config()->integer('signatures.pending_seconds'))->toIso8601ZuluString(),
        ]);
    }

    /** Completes the acta with the phone of the session; the week comes back as the acta left it, the one it was begun for. */
    public function answer(AppWeekAnswerRequest $request, WeekSignableSource $source, DocumentSignatures $signatures, string $tenant, string $start): JsonResponse
    {
        [$person, $week] = $this->weekOf(self::date($start));
        $signer = Signer::person($person->id);
        $begunFor = null;
        $result = $signatures->completeWithAppPhone($request->pendingId(), $request->signature(), function (string $id, SignableDocument $frozen) use ($source, $signer, &$begunFor): bool {
            $begunFor = $frozen->reference;

            return $source->signed($frozen, $signer, $id);
        });

        if ($result->status === 'unverified') {
            // Ids only: never the signature or the body.
            Log::warning('attendance.week_unverified', ['employee_id' => $person->id, 'via' => 'app']);

            return self::json(['code' => 'signature_invalid'], 422);
        }

        $week = is_string($begunFor) ? $this->weekOf(self::date($begunFor))[1] : $week;

        // A text that changed before the acta was reached is a week that changed, unless it was confirmed meanwhile.
        return $result->status === 'signed' ? self::json(['week' => PersonWeek::forApp($person->id, $person->name, $week)], 201)
            : $this->refused($source->refusal() ?? ($result->status === 'changed' ? 'week_changed' : 'already_confirmed'), $person, $week, 201);
    }

    /** A confirmation given before gives the week back with `$answered`; any other reason refuses the answer. */
    private function refused(string $reason, RosterEntry $person, WeekPeriod $week, int $answered): JsonResponse
    {
        $view = PersonWeek::forApp($person->id, $person->name, $week);

        if ($reason === 'already_confirmed' || ($reason === 'week_changed' && $view['status'] === 'confirmed')) {
            return self::json(['week' => $view], $answered);
        }

        return self::json(['code' => 'week_rejected', 'reason' => $reason, ...(in_array($reason, ['week_changed', 'uncovered_days'], true) ? ['week' => $view] : [])], 422);
    }

    /**
     * The person of the session and their week holding `$date`, in the zone of their center; with none, the last one that is over.
     *
     * @return array{RosterEntry, WeekPeriod}
     */
    private function weekOf(?CarbonImmutable $date): array
    {
        $employeeId = $this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
        $person = $this->roster->find($employeeId) ?? abort(404);
        $timezone = $this->timezones->forCenter($person->workCenterId);

        return [$person, $date === null ? WeekPeriod::containing(CarbonImmutable::now()->subWeek(), $timezone) : WeekPeriod::ofDate($date, $timezone)];
    }

    /** A date of the route (Y-m-d by its pattern); one that does not exist is a 404. */
    private static function date(string $date): CarbonImmutable
    {
        [$year, $month, $day] = array_map(intval(...), explode('-', $date));
        abort_unless(checkdate($month, $day, $year), 404);

        return CarbonImmutable::create($year, $month, $day) ?? abort(404);
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
