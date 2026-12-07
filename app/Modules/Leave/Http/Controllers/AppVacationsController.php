<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Leave\Actions\CancelRequest;
use App\Modules\Leave\Actions\RequestLeave;
use App\Modules\Leave\Exceptions\AlreadyDecided;
use App\Modules\Leave\Exceptions\RequestRefused;
use App\Modules\Leave\Http\Requests\AppLeaveRequest;
use App\Modules\Leave\Support\Decider;
use App\Modules\Leave\Support\PortalVacationsPages;
use App\Modules\WorkerAccess\Contracts\WorkerApp;
use Illuminate\Http\JsonResponse;
use LogicException;

/**
 * «Vacaciones» in the app (contract docs/api/jornada.md §3), with the rules of the portal's (PortalVacationsController): the
 * app's session says who the person is, and only ever shows, and acts on, what is theirs. Asking for days and cancelling take a
 * recent proof (the route's). A refusal goes back by its reason, for the app to word it.
 */
final readonly class AppVacationsController
{
    public function __construct(private WorkerApp $app) {}

    public function show(): JsonResponse
    {
        return self::json(PortalVacationsPages::forApp($this->employeeId()));
    }

    /** What the dates would be as a request, before sending it: nothing is written. */
    public function preview(AppLeaveRequest $request, RequestLeave $ask): JsonResponse
    {
        try {
            $plan = $ask->preview($this->employeeId(), $request->typeId(), $request->startsOn(), $request->endsOn());
        } catch (RequestRefused $refused) {
            return self::json(['code' => 'leave_refused', 'reason' => $refused->reason], 422);
        }

        return self::json(['workingDays' => $plan['workingDays'], 'hadBalance' => $plan['hadBalance'], 'shortBy' => $plan['shortBy'], 'continuousNotice' => $plan['continuousNotice']]);
    }

    public function store(AppLeaveRequest $request, RequestLeave $ask): JsonResponse
    {
        try {
            $asked = $ask->handle($this->employeeId(), $request->typeId(), $request->startsOn(), $request->endsOn(), $request->note());
        } catch (RequestRefused $refused) {
            return self::json(['code' => 'leave_refused', 'reason' => $refused->reason], 422);
        }

        return self::json(['request' => PortalVacationsPages::one($asked)], 201);
    }

    /** The person cancels a request of theirs; one that is not theirs does not exist. */
    public function cancel(string $tenant, string $request, CancelRequest $cancel): JsonResponse
    {
        try {
            $cancelled = $cancel->handle($request, Decider::requester($this->employeeId()));
        } catch (AlreadyDecided) {
            return self::json(['code' => 'already_decided'], 422);
        }

        return self::json(['request' => PortalVacationsPages::one($cancelled)]);
    }

    private function employeeId(): string
    {
        return $this->app->current()->employeeId ?? throw new LogicException('This route takes no session of the app.');
    }

    /** @param  array<string, mixed>  $body */
    private static function json(array $body, int $status = 200): JsonResponse
    {
        return response()->json($body, $status)->header('Cache-Control', 'no-store, private');
    }
}
