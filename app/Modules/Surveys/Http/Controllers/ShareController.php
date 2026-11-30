<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\ShareSurvey;
use App\Modules\Surveys\Actions\UnshareSurvey;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\ShareSurveyRequest;
use App\Modules\Surveys\Support\SurveyPages;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** The members a survey is shared with. */
final class ShareController extends Controller
{
    /** Whom it can be shared with, for the search of the dialog (`?q=`). */
    public function options(ManageSurveyRequest $request, SurveyPages $pages): JsonResponse
    {
        return response()->json($pages->shareOptions($request->survey(), $request->string('q')->toString()));
    }

    public function store(ShareSurveyRequest $request, mixed $tenant, ShareSurvey $share): RedirectResponse
    {
        $share->handle($request->survey(), $request->userId());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta compartida.']);

        return to_route('tenant.surveys.show', [$tenant, $request->survey()->id, ...$request->detailTab()]);
    }

    public function destroy(ManageSurveyRequest $request, mixed $tenant, string $survey, int $user, UnshareSurvey $unshare): RedirectResponse
    {
        $unshare->handle($request->survey(), $user);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Dejaste de compartir la encuesta.']);

        return to_route('tenant.surveys.show', [$tenant, $request->survey()->id, ...$request->detailTab()]);
    }
}
