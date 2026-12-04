<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Http\Requests\Api\PreviewInvitationRequest;
use App\Modules\WorkerAccess\Support\AppChallenges;
use App\Modules\WorkerAccess\Support\AppCompany;
use App\Modules\WorkerAccess\Support\AppInvitations;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/** What the app shows before the person creates the key of their phone: the company, never who the invitation is for. */
final readonly class InvitationController
{
    /** Seconds the challenge to register is good for: the person reads, and unlocks their phone. */
    private const int CHALLENGE_SECONDS = 300;

    public function __construct(private AppInvitations $invitations, private AppChallenges $challenges, private Companies $companies) {}

    public function preview(PreviewInvitationRequest $request): JsonResponse
    {
        $link = $this->invitations->find($request->string('token')->toString()) ?? throw new WorkerApiError('invitation_unusable', 410);
        $challenge = $this->challenges->issue("register:{$link->id}", self::CHALLENGE_SECONDS);
        Log::info('worker_access.invitation_previewed', ['link_id' => $link->id]);

        return response()->json([
            'company' => AppCompany::of($this->companies->current()),
            'challenge' => $challenge['challenge'],
            'challengeExpiresAt' => $challenge['expiresAt']->toIso8601ZuluString(),
        ]);
    }
}
