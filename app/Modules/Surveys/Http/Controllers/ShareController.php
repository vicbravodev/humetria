<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\ShareSurvey;
use App\Modules\Surveys\Actions\UnshareSurvey;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\ShareSurveyRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** The members a survey is shared with. */
final class ShareController extends Controller
{
    public function store(ShareSurveyRequest $request, ShareSurvey $share): RedirectResponse
    {
        $share->handle($request->survey(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta compartida.']);

        return back();
    }

    public function destroy(ManageSurveyRequest $request, mixed $tenant, string $survey, int $user, UnshareSurvey $unshare): RedirectResponse
    {
        $unshare->handle($request->survey(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dejaste de compartir la encuesta.']);

        return back();
    }
}
