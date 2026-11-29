<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\SaveDraft;
use App\Modules\Surveys\Actions\StartNewVersion;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\SaveDraftRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** The versions of a survey as the builder edits them. A version of another survey is a 404. */
final class BuilderController extends Controller
{
    public function save(SaveDraftRequest $request, mixed $tenant, string $survey, string $version, SaveDraft $save): RedirectResponse
    {
        $save->handle($request->survey()->versions()->findOrFail($version), $request->definition());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta guardada.']);

        return back();
    }

    public function startVersion(ManageSurveyRequest $request, StartNewVersion $start): RedirectResponse
    {
        $start->handle($request->survey());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Versión nueva creada.']);

        return back();
    }
}
