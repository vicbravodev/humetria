<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\WorkerAccess\Actions\EnterWithAppPhone;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Http\Requests\Api\EnterRequest;
use App\Modules\WorkerAccess\Http\Requests\Api\SessionChallengeRequest;
use App\Modules\WorkerAccess\Models\WorkerCredential;
use App\Modules\WorkerAccess\Support\AppChallenges;
use App\Modules\WorkerAccess\Support\AppPerson;
use App\Modules\WorkerAccess\Support\AppSession;
use App\Modules\WorkerAccess\Support\AppSessions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/** Entering and leaving the app. The challenge is answered the same whether the phone exists or not. */
final readonly class SessionController
{
    public function __construct(private AppChallenges $challenges) {}

    public function challenge(SessionChallengeRequest $request): JsonResponse
    {
        $challenge = $this->challenges->issue('session:'.Str::lower($request->string('deviceKeyId')->toString()), config()->integer('worker_access.webauthn.challenge_seconds'));

        return response()->json(['challenge' => $challenge['challenge'], 'challengeExpiresAt' => $challenge['expiresAt']->toIso8601ZuluString()]);
    }

    public function store(EnterRequest $request, EnterWithAppPhone $enter): JsonResponse
    {
        $deviceKeyId = Str::lower($request->string('deviceKeyId')->toString());
        $challenge = $this->challenges->take("session:{$deviceKeyId}", $request->string('challenge')->toString()) ?? throw new WorkerApiError('challenge_expired', 422);
        $entered = $enter->handle($deviceKeyId, $challenge, $request->string('signature')->toString());

        return response()->json(['session' => $entered['session'], 'person' => AppPerson::of($entered['person']->name)], 201);
    }

    public function destroy(Request $request): Response
    {
        $session = AppSession::of($request);
        AppSessions::close(WorkerCredential::query()->findOrFail($session->keyId));
        Log::info('worker_access.app_left', ['key_id' => $session->keyId, 'employee_id' => $session->identity->employeeId]);

        return response()->noContent();
    }
}
