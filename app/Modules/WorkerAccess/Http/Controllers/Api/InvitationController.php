<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Http\Controllers\Api;

use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\WorkerAccess\Actions\OpenStoreReviewAccess;
use App\Modules\WorkerAccess\Exceptions\WorkerApiError;
use App\Modules\WorkerAccess\Http\Requests\Api\PreviewInvitationRequest;
use App\Modules\WorkerAccess\Models\WorkerAccessLink;
use App\Modules\WorkerAccess\Support\AppChallenges;
use App\Modules\WorkerAccess\Support\AppCompany;
use App\Modules\WorkerAccess\Support\AppInvitations;
use App\Modules\WorkerAccess\Support\AppPerson;
use App\Modules\WorkerAccess\Support\PortalPeople;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Log;

/**
 * What the app shows before the person creates the key of their phone: the company, and the first name and center of who the
 * invitation is for, to greet them (owner's decision, 2026-12-08). Never the full name: a guessed code shows only a first name.
 */
final readonly class InvitationController
{
    /** Seconds the challenge to register is good for: the person reads, and unlocks their phone. */
    private const int CHALLENGE_SECONDS = 300;

    public function __construct(private AppInvitations $invitations, private AppChallenges $challenges, private Companies $companies, private PortalPeople $people, private WorkCenters $workCenters, private OpenStoreReviewAccess $review) {}

    /**
     * By its link's token, or by its short code: then the answer hands the token, for the app to go on as with the link (the code
     * opens what the link opens, nothing more). An unknown code and one that cannot be a code get the same 410. The stores'
     * review code (StoreReview) issues a new invitation of the reviewer and goes on with it.
     */
    public function preview(PreviewInvitationRequest $request): JsonResponse
    {
        $byCode = $request->has('code');
        $code = $byCode ? WorkerAccessLink::normalizeCode($request->string('code')->toString()) : null;
        $link = $byCode
            ? ($code === null ? null : ($this->review->handle($code) ?? $this->invitations->findByCode($code)))
            : $this->invitations->find($request->string('token')->toString());
        $token = $byCode ? $link?->token() : null;

        $person = $link === null ? null : $this->people->find($link->employee_id);
        if ($link === null || $person === null || ($byCode && $token === null)) {
            throw new WorkerApiError('invitation_unusable', 410);
        }

        $challenge = $this->challenges->issue("register:{$link->id}", self::CHALLENGE_SECONDS);
        Log::info('worker_access.invitation_previewed', ['link_id' => $link->id, 'via' => $byCode ? 'code' : 'link']);

        return response()->json([
            'company' => AppCompany::of($this->companies->current()),
            'person' => ['firstName' => AppPerson::of($person->name)['firstName']],
            'center' => $person->workCenterId === null ? null : $this->workCenters->findActive($person->workCenterId)?->name,
            'challenge' => $challenge['challenge'],
            'challengeExpiresAt' => $challenge['expiresAt']->toIso8601ZuluString(),
            ...($token === null ? [] : ['token' => $token]),
        ]);
    }
}
