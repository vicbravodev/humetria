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
use App\Modules\Surveys\Models\SurveyVersion;
use App\Modules\Surveys\Support\ApplicationAvailability;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Surveys\Support\SendingStop;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The open link of an application (/s/{token}): anyone who has it answers, as many people as come, only while it is open.
 * No account: the token is the credential, found by its hash, and only an application by open link has one that leads
 * here. The questions travel only while it takes answers.
 */
final class OpenLinkController extends Controller
{
    public const string ANONYMOUS_NOTICE = 'Sus respuestas son anónimas: no se guarda su nombre ni la hora en que contesta.';

    public const string IDENTIFIED_NOTICE = 'Esta encuesta registra su nombre junto con sus respuestas y RH puede verlas.';

    public function __construct(private readonly Companies $companies, private readonly SendingStop $sendingStop) {}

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
        $survey = Survey::query()->findOrFail($application->survey_id);
        $definition = SurveyVersion::query()->findOrFail($application->version_id)->definition;
        $anonymous = $survey->mode === SurveyMode::Anonymous;

        return Inertia::render('surveys/respond', [
            'state' => $state,
            'mode' => $survey->mode->value,
            'companyName' => $this->companies->current()->tradeName,
            'title' => $survey->name,
            'definition' => $state === 'answering' ? $definition : null,
            'fields' => $this->fields($definition, $application->field_values),
            'askName' => ! $anonymous,
            'notice' => $anonymous ? self::ANONYMOUS_NOTICE : self::IDENTIFIED_NOTICE,
            'minGroupWarning' => $anonymous && $application->min_group === 1,
            'submitUrl' => route('surveys.open.submit', $token),
            'opensOn' => self::day($application->opens_on),
            'closesOn' => self::day($application->closes_on),
        ]);
    }

    /**
     * The fields of the application with their values, by the labels of its version, in the version's order.
     *
     * @param  array<array-key, mixed>  $definition
     * @param  array<array-key, mixed>  $values
     * @return list<array{label: string, value: string}>
     */
    private function fields(array $definition, array $values): array
    {
        $fields = [];
        foreach (is_array($definition['fields'] ?? null) ? $definition['fields'] : [] as $field) {
            $value = is_array($field) && is_string($field['key'] ?? null) ? $values[$field['key']] ?? null : null;
            if (is_string($value) && is_string($field['label'] ?? null)) {
                $fields[] = ['label' => $field['label'], 'value' => $value];
            }
        }

        return $fields;
    }

    /** «jueves 3 de diciembre», as the person reads a day. */
    private static function day(CarbonImmutable $day): string
    {
        return $day->isoFormat('dddd D [de] MMMM');
    }
}
