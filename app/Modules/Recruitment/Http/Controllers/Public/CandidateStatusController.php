<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Public;

use App\Modules\Recruitment\Actions\AnswerOffer;
use App\Modules\Recruitment\Actions\FileDataRequest;
use App\Modules\Recruitment\Actions\LeaveTalentPool;
use App\Modules\Recruitment\Actions\OpposeAi;
use App\Modules\Recruitment\Actions\RenewTalentPool;
use App\Modules\Recruitment\Actions\SetWhatsAppConsent;
use App\Modules\Recruitment\Actions\WithdrawApplication;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Http\Middleware\ResolveCareersTenant;
use App\Modules\Recruitment\Http\Requests\CandidateDataRequestRequest;
use App\Modules\Recruitment\Http\Requests\CandidateLinkRequest;
use App\Modules\Recruitment\Http\Requests\WhatsAppConsentRequest;
use App\Modules\Recruitment\Jobs\SendCandidateLink;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\CandidateLinks;
use App\Modules\Recruitment\Support\CandidateStatusPage;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Inertia\Inertia;
use Symfony\Component\HttpFoundation\Response;

/**
 * The candidate's personal link: opening it shows «Ver mi postulación» and spends nothing (mail filters open links ahead
 * of the person); the button spends it and opens the cookie of an hour. With it, the status of their applications and
 * what they may do there. Without it, or with a link that does not work, one screen whatever the cause.
 */
final readonly class CandidateStatusController
{
    private const string ACCESS_OVER = 'No guardamos su solicitud: su acceso a esta página venció. Vuelva a entrar con su enlace o pida uno nuevo.';

    public function __construct(private CandidateLinks $links) {}

    public function enter(Request $request, string $company, string $token): Response
    {
        if (! $this->links->opens($token)) {
            return $this->expired($request);
        }

        return self::private(Inertia::render('recruitment/public/link', ['company' => ResolveCareersTenant::company($request)->tradeName])->toResponse($request));
    }

    public function open(string $company, string $token): RedirectResponse
    {
        $candidateId = $this->links->spend($token);

        if ($candidateId === null) {
            return redirect()->route('careers.status.enter', [$company, $token]);
        }

        return redirect()->route('careers.status.show', $company)->withCookie($this->links->cookie($candidateId));
    }

    public function show(Request $request, CandidateStatusPage $page): Response
    {
        $candidate = $this->links->candidate($request);

        if ($candidate === null) {
            return $this->expired($request);
        }

        return self::private(Inertia::render('recruitment/public/status', $page->show($candidate, ResolveCareersTenant::company($request)))->toResponse($request));
    }

    public function withdraw(Request $request, string $company, string $application, WithdrawApplication $withdraw): RedirectResponse
    {
        $candidate = $this->links->candidate($request);

        if ($candidate !== null) {
            $found = Application::query()->where('candidate_id', $candidate->id)->where('disposition', Disposition::Active)->find($application);

            abort_if($found === null || ! $withdraw->handle($found), 404);
        }

        return redirect()->route('careers.status.show', $company);
    }

    /** «Acepto la oferta». */
    public function acceptOffer(Request $request, string $company, string $offer, AnswerOffer $answer): RedirectResponse
    {
        return $this->answer($request, $company, $offer, true, $answer);
    }

    /** «Declino la oferta»: no reason asked. */
    public function declineOffer(Request $request, string $company, string $offer, AnswerOffer $answer): RedirectResponse
    {
        return $this->answer($request, $company, $offer, false, $answer);
    }

    /**
     * An ARCO request from the personal link. The page sends the ones with the person's words in the background: no session
     * keeps a validation error here, so those answer in JSON (422 when refused, or when their hour is over); the plain button follows the redirect.
     */
    public function dataRequest(CandidateDataRequestRequest $request, string $company, FileDataRequest $file): RedirectResponse|JsonResponse
    {
        $candidate = $this->links->candidate($request);

        if ($candidate !== null) {
            $file->handle($candidate, $request->type(), $request->details());
        }

        if (! $request->expectsJson()) {
            return redirect()->route('careers.status.show', $company);
        }

        // Nothing was kept without their cookie: never say it was. The page shows it where it shows any refusal of the form.
        return ($candidate === null
            ? response()->json(['message' => self::ACCESS_OVER, 'errors' => ['details' => [self::ACCESS_OVER]]], 422)
            : response()->json(['filed' => true], 201))->header('Cache-Control', 'no-store, private');
    }

    public function opposeAi(Request $request, string $company, OpposeAi $oppose): RedirectResponse
    {
        return $this->asCandidate($request, $company, $oppose->handle(...));
    }

    /** «Renovar mi permiso» of the talent pool, from the email that asks for it 30 days before it ends. */
    public function renewTalentPool(Request $request, string $company, RenewTalentPool $renew): RedirectResponse
    {
        return $this->asCandidate($request, $company, $renew->handle(...));
    }

    /** «Salir de la bolsa de talento»: at once, with no step of RH. */
    public function leaveTalentPool(Request $request, string $company, LeaveTalentPool $leave): RedirectResponse
    {
        return $this->asCandidate($request, $company, $leave->handle(...));
    }

    /** «Avisos por WhatsApp»: the candidate accepts them or takes them back; RH never does it for them. */
    public function whatsApp(WhatsAppConsentRequest $request, string $company, SetWhatsAppConsent $set): RedirectResponse
    {
        return $this->asCandidate($request, $company, fn (Candidate $candidate) => $set->handle($candidate, $request->given()));
    }

    /** The same answer whether the email is a candidate's or not: the link, if any, leaves by the queue. */
    public function requestLink(CandidateLinkRequest $request): JsonResponse
    {
        // Every candidate of the email still in force, the newest first: a second application not yet merged by RH is its
        // own candidate with its own link, all reaching the same inbox. Five at most, since anyone may file applications in
        // someone else's name.
        $candidates = Candidate::query()->whereNull('blocked_at')->where('email', $request->email())->latest()->limit(5)->get(['id', 'tenant_id']);

        foreach ($candidates as $candidate) {
            SendCandidateLink::dispatch($candidate->tenant_id, $candidate->id);
        }

        Log::info('recruitment.candidate_link_requested', ['matched' => $candidates->isNotEmpty()]);

        return response()->json(['requested' => true], 202)->header('Cache-Control', 'no-store, private');
    }

    /**
     * Only an offer of one of their own applications, else a 404; one no longer open to an answer (replaced, expired, already
     * answered) answers nothing, and the page shows where it stands.
     */
    private function answer(Request $request, string $company, string $offer, bool $accept, AnswerOffer $answer): RedirectResponse
    {
        $candidate = $this->links->candidate($request);

        if ($candidate !== null) {
            $found = Offer::query()->whereIn('application_id', Application::query()->where('candidate_id', $candidate->id)->select('id'))->find($offer) ?? abort(404);
            $answer->handle($found, $accept, $request->ip() ?? '', $request->userAgent() ?? '');
        }

        return redirect()->route('careers.status.show', $company);
    }

    /** @param  callable(Candidate): mixed  $action */
    private function asCandidate(Request $request, string $company, callable $action): RedirectResponse
    {
        $candidate = $this->links->candidate($request);

        if ($candidate !== null) {
            $action($candidate);
        }

        return redirect()->route('careers.status.show', $company);
    }

    private function expired(Request $request): Response
    {
        $company = ResolveCareersTenant::company($request);

        return self::private(Inertia::render('recruitment/public/link-expired', [
            'company' => $company->tradeName,
            'requestUrl' => route('careers.status.link', $company->slug),
        ])->toResponse($request)->setStatusCode(410));
    }

    private static function private(Response $response): Response
    {
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
