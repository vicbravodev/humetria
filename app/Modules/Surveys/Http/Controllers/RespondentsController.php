<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Http\Requests\ReadSurveyRequest;
use App\Modules\Surveys\Support\RespondentsPage;
use Inertia\Inertia;
use Inertia\Response;

/** The view by person of an application of an identified survey the person sees. */
final class RespondentsController extends Controller
{
    public function __invoke(ReadSurveyRequest $request, mixed $tenant, string $survey, string $application, RespondentsPage $page): Response
    {
        $seen = $request->survey();

        return Inertia::render('surveys/respondents', $page->for($seen, $seen->applications()->findOrFail($application), $request->search(), $request->query('show') === 'pending'));
    }
}
