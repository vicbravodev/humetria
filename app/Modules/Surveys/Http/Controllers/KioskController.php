<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Http\SharedDevice;
use App\Modules\Surveys\Actions\StartKiosk;
use App\Modules\Surveys\Actions\SubmitResponse;
use App\Modules\Surveys\Enums\EntryChannel;
use App\Modules\Surveys\Enums\SurveyMode;
use App\Modules\Surveys\Exceptions\ApplicationUnavailable;
use App\Modules\Surveys\Http\Requests\StartKioskRequest;
use App\Modules\Surveys\Http\Requests\SubmitOpenLinkRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\AnswerGate;
use App\Modules\Surveys\Support\Kiosk\KioskPass;
use App\Modules\Surveys\Support\Respondent;
use App\Modules\Surveys\Support\RespondPage;
use App\Modules\Tenancy\Contracts\Companies;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * Modo tableta: a company tablet where people answer an open-link application one after another (/s/k/{slug}/{application}).
 * Opening it signs the person out of the panel on that device and leaves only an httpOnly cookie (KioskPass) that answers
 * this application while it takes answers. A tablet without it, or with one of another application or company, gets a 404.
 */
final class KioskController extends Controller
{
    /** The tablet keeps its pass until the browser forgets it: whether it still answers is asked on every request. */
    private const int COOKIE_MINUTES = 60 * 24 * 365;

    public function __construct(private readonly Companies $companies, private readonly AnswerGate $gate, private readonly RespondPage $respondPage) {}

    /** From the panel: the pass first (refused, the person stays signed in), then out of the panel, then to the tablet. */
    public function start(StartKioskRequest $request, mixed $tenant, string $survey, string $application, StartKiosk $start): RedirectResponse
    {
        $pass = $start->handle($request->survey()->applications()->findOrFail($application), $request->user() ?? abort(403));

        // Out of the panel on this device: the session, its token and «recordarme» (logout forgets its cookie and rotates it).
        Auth::guard('web')->logout();
        $request->session()->invalidate();
        $request->session()->regenerateToken();
        // And out of the browser's history: the key of the panel's encrypted pages is forgotten, so «Atrás» finds the login.
        Inertia::clearHistory();

        // Strict: only this site's own pages send it. httpOnly: no script on the tablet reads it. The device stays marked as
        // shared, so a sign-in on it with single sign-on asks the provider for the password again.
        return to_route('surveys.kiosk.show', [$this->companies->current()->slug, $pass->applicationId])
            ->withCookie(cookie(KioskPass::COOKIE, $pass->value(), self::COOKIE_MINUTES, '/s/k', httpOnly: true, sameSite: 'strict'))
            ->withCookie(cookie(SharedDevice::COOKIE, '1', self::COOKIE_MINUTES, '/', httpOnly: true));
    }

    public function show(Request $request, string $tenant, string $application): Response
    {
        $kiosk = $this->enter($request, $application);

        return $this->page($kiosk, $this->gate->reason($kiosk, null)->value ?? 'answering');
    }

    /**
     * The thanks once it is in, or why it was not taken; answers that do not hold go back to the same page with their errors.
     */
    public function submit(SubmitOpenLinkRequest $request, string $tenant, string $application, SubmitResponse $submit): Response
    {
        $kiosk = $this->enter($request, $application);

        try {
            $respondent = $this->identified($kiosk) ? Respondent::openIdentified($request->respondentName()) : Respondent::openAnonymous();
            $submit->handle($kiosk, $respondent, $request->answers());
        } catch (ApplicationUnavailable $unavailable) {
            return $this->page($kiosk, $unavailable->reason->value);
        } catch (ValidationException $refused) {
            throw $refused->redirectTo($request->url());
        }

        return $this->page($kiosk, 'thanks');
    }

    /** The application of the address, in the company of the slug, only for the pass of this very application. */
    private function enter(Request $request, string $id): Application
    {
        $application = Application::query()->where('entry', EntryChannel::OpenLink)->find($id);
        abort_unless($application !== null && (KioskPass::from($request)?->allows($application) ?? false), 404);

        return $application;
    }

    private function page(Application $application, string $state): Response
    {
        return $this->respondPage->kiosk($application, $state, route('surveys.kiosk.submit', [$this->companies->current()->slug, $application->id]), askName: $this->identified($application));
    }

    private function identified(Application $application): bool
    {
        return Survey::query()->findOrFail($application->survey_id)->mode === SurveyMode::Identified;
    }
}
