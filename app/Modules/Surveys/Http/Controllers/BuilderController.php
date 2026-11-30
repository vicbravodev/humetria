<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\SaveDraft;
use App\Modules\Surveys\Actions\StartNewVersion;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\SaveDraftRequest;
use App\Modules\Surveys\Support\SurveyPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The versions of a survey as the builder edits them. A version of another survey is a 404. */
final class BuilderController extends Controller
{
    /** A version to edit or, frozen or for whoever does not manage the survey, to read. */
    public function show(Request $request, mixed $tenant, string $survey, string $version, SurveyPages $pages): Response
    {
        return Inertia::render('surveys/builder', $pages->builder($request->user() ?? abort(403), $survey, $version));
    }

    public function save(SaveDraftRequest $request, mixed $tenant, string $survey, string $version, SaveDraft $save): RedirectResponse
    {
        $saved = $save->handle($request->survey()->versions()->findOrFail($version), $request->definition());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta guardada.']);

        return to_route('tenant.surveys.builder', [$tenant, $saved->survey_id, $saved->id]);
    }

    public function startVersion(ManageSurveyRequest $request, mixed $tenant, StartNewVersion $start): RedirectResponse
    {
        $version = $start->handle($request->survey());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Versión nueva creada.']);

        return to_route('tenant.surveys.builder', [$tenant, $version->survey_id, $version->id]);
    }
}
