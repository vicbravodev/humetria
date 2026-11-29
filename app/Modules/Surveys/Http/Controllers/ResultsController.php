<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Http\Requests\ReadSurveyRequest;
use App\Modules\Surveys\Support\ResultsPage;
use App\Modules\Surveys\Support\SurveyAccess;
use Inertia\Inertia;
use Inertia\Response;

/** The results of a survey the person sees: of one of its applications. */
final class ResultsController extends Controller
{
    public function application(ReadSurveyRequest $request, mixed $tenant, string $survey, string $application, ResultsPage $page, SurveyAccess $access): Response
    {
        $seen = $request->survey();

        return Inertia::render('surveys/results', $page->application(
            $seen,
            $seen->applications()->findOrFail($application),
            $request->cut(),
            $access->canManage($request->user() ?? abort(403), $seen),
        ));
    }
}
