<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\AnalyzeVacancy;
use App\Modules\Recruitment\Actions\AssessCandidate;
use App\Modules\Recruitment\Actions\DraftAd;
use App\Modules\Recruitment\Actions\FindOpportunities;
use App\Modules\Recruitment\Actions\ProposeQuestions;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;

/**
 * The AI of support, each a button HR presses (never on its own, and throttled per person): on a vacancy for whoever
 * manages vacancies, on a candidate for whoever reviews them. What it proposes comes back once (flash) for HR to accept,
 * edit or discard; only the analysis of the vacancy and the assessment of a CV are kept. A refusal is an error on `ai`.
 */
final readonly class AiController
{
    public function analyze(mixed $tenant, string $vacancy, AnalyzeVacancy $analyze): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        $analyze->handle(Vacancy::query()->findOrFail($vacancy));

        return back();
    }

    public function ad(mixed $tenant, string $vacancy, DraftAd $draft): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        Inertia::flash('adDraft', $draft->handle(Vacancy::query()->findOrFail($vacancy)));

        return back();
    }

    public function questions(mixed $tenant, string $vacancy, ProposeQuestions $propose): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        Inertia::flash('kitProposals', $propose->handle(Vacancy::query()->findOrFail($vacancy)));

        return back();
    }

    public function opportunities(mixed $tenant, string $vacancy, FindOpportunities $find): RedirectResponse
    {
        Gate::authorize('manage-vacancies');
        Inertia::flash('opportunities', $find->handle(Vacancy::query()->findOrFail($vacancy)));

        return back();
    }

    /** «Evaluar con IA» of an application of a candidate who is not blocked. */
    public function assess(Request $request, mixed $tenant, string $application, AssessCandidate $assess): RedirectResponse
    {
        Gate::authorize('review-candidates');
        $model = Application::query()->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at'))->findOrFail($application);
        $assess->handle($model, $request->user()->id ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Evaluación de la IA lista. Es un punto de partida: la decisión es de quien entrevista.']);

        return back();
    }
}
