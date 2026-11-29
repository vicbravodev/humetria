<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\SubmitResponse;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Exceptions\ApplicationUnavailable;
use App\Modules\Surveys\Http\Requests\SubmitPersonalLinkRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Invitation;
use App\Modules\Surveys\Support\ApplicationAvailability;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Surveys\Support\RespondPage;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * The personal link of an invitation (/s/r/{token}): the person of the roster answers once, with no account. The token is
 * the credential, found by its hash; who they are is their invitation's, never something they type. Opening it spends
 * nothing (mail filters open links); the answer marks the invitation «ya contestó» under its lock (SubmitResponse).
 */
final class RespondController extends Controller
{
    public function __construct(private readonly Companies $companies, private readonly SendingStop $sendingStop, private readonly RespondPage $respondPage) {}

    public function show(string $token): Response
    {
        [$invitation, $application] = $this->enter($token);

        return $this->page($application, $token, $this->reason($invitation, $application)->value ?? 'answering');
    }

    /** The thanks once it is in, or why it was not taken; answers that do not hold go back to the survey's page. */
    public function submit(SubmitPersonalLinkRequest $request, string $token, SubmitResponse $submit): Response
    {
        [$invitation, $application] = $this->enter($token);

        try {
            $submit->handle($application, Respondent::roster($invitation), $request->answers());
        } catch (ApplicationUnavailable $unavailable) {
            return $this->page($application, $token, $unavailable->reason->value);
        } catch (ValidationException $refused) {
            throw $refused->redirectTo(SubmitPersonalLinkRequest::page($token));
        }

        return $this->page($application, $token, 'thanks');
    }

    /**
     * The invitation of the link and its application, inside their company; a 404 for any token that is not a live link's.
     *
     * @return array{Invitation, Application}
     */
    private function enter(string $token): array
    {
        $invitation = Invitation::query()->withoutGlobalScopes()->where('token_hash', Invitation::hashToken($token))->first() ?? abort(404);
        $this->companies->enter($invitation->tenant_id);

        return [$invitation, Application::query()->findOrFail($invitation->application_id)];
    }

    /** Why it takes no answer now, in the order SubmitResponse refuses one, so opening it and sending agree. */
    private function reason(Invitation $invitation, Application $application): ?UnavailableReason
    {
        return match (true) {
            $this->sendingStop->reason() !== null => UnavailableReason::Suspended,
            $application->entry !== EntryChannel::Roster => UnavailableReason::Invalid,
            default => ApplicationAvailability::reason($application) ?? match (true) {
                $invitation->cancelled => UnavailableReason::Cancelled,
                $invitation->answered => UnavailableReason::Answered,
                default => null,
            },
        };
    }

    private function page(Application $application, string $token, string $state): Response
    {
        return $this->respondPage->render($application, $state, route('surveys.respond.submit', $token), askName: false);
    }
}
