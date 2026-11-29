<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\SubmitResponse;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Enums\UnavailableReason;
use App\Modules\Surveys\Exceptions\ApplicationUnavailable;
use App\Modules\Surveys\Http\Requests\SubmitOpenLinkRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\ApplicationAvailability;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Surveys\Support\RespondPage;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Validation\ValidationException;
use Inertia\Response;

/**
 * The open link of an application (/s/{token}): anyone who has it answers, as many people as come, only while it is open.
 * No account: the token is the credential, found by its hash, and only an application by open link has one that leads
 * here. The questions travel only while it takes answers.
 */
final class OpenLinkController extends Controller
{
    public function __construct(private readonly Companies $companies, private readonly SendingStop $sendingStop, private readonly RespondPage $respondPage) {}

    public function show(string $publicToken): Response
    {
        $application = $this->enter($publicToken);
        $reason = $this->sendingStop->reason() !== null ? UnavailableReason::Suspended : ApplicationAvailability::reason($application);

        return $this->page($application, $publicToken, $reason->value ?? 'answering');
    }

    /**
     * The thanks once it is in, or why it was not taken. Answers that do not hold go back to the survey's page with their
     * errors (a JSON request gets them as a 422), never to the session's «previous» page: the page sends no referrer.
     */
    public function submit(SubmitOpenLinkRequest $request, string $publicToken, SubmitResponse $submit): Response
    {
        $application = $this->enter($publicToken);
        $mode = Survey::query()->findOrFail($application->survey_id)->mode;

        try {
            $respondent = $mode === SurveyMode::Identified ? Respondent::openIdentified($request->respondentName()) : Respondent::openAnonymous();
            $submit->handle($application, $respondent, $request->answers());
        } catch (ApplicationUnavailable $unavailable) {
            return $this->page($application, $publicToken, $unavailable->reason->value);
        } catch (ValidationException $refused) {
            throw $refused->redirectTo(SubmitOpenLinkRequest::page($publicToken));
        }

        return $this->page($application, $publicToken, 'thanks');
    }

    /** The application of the link, inside its company; a 404 for any token that is not an open link's. */
    private function enter(string $token): Application
    {
        $application = Application::query()->withoutGlobalScopes()
            ->where('public_token_hash', hash('sha256', $token))
            ->where('entry', EntryChannel::OpenLink)
            ->first() ?? abort(404);
        $this->companies->enter($application->tenant_id);

        return $application;
    }

    private function page(Application $application, string $token, string $state): Response
    {
        $identified = Survey::query()->findOrFail($application->survey_id)->mode === SurveyMode::Identified;

        return $this->respondPage->render($application, $state, route('surveys.open.submit', $token), askName: $identified);
    }
}
