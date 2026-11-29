<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Http\Requests\ReadSurveyRequest;
use App\Modules\Surveys\Support\FieldSuggestions;
use App\Modules\Surveys\Support\ResultsPage;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Http\JsonResponse;
use Inertia\Inertia;
use Inertia\Response;

/** The results of a survey the person sees: of one of its applications or summed by a field, and the texts of its open questions. */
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

    /** The results of the survey summed over its applications with one value of a field: `?field=&value=`. */
    public function pool(ReadSurveyRequest $request, mixed $tenant, string $survey, ResultsPage $page, SurveyAccess $access): Response
    {
        $seen = $request->survey();

        return Inertia::render('surveys/results', $page->pool(
            $seen,
            $request->string('field')->toString(),
            $request->string('value')->trim()->toString(),
            $access->canManage($request->user() ?? abort(403), $seen),
        ));
    }

    /**
     * The values a field took in the applications of the survey, for the value of a sum: each once, by name, the ones with
     * what was typed.
     */
    public function values(ReadSurveyRequest $request, mixed $tenant, string $survey, string $field): JsonResponse
    {
        return response()->json(array_map(
            fn (string $value): array => ['value' => $value, 'label' => $value],
            FieldSuggestions::for($request->survey(), $field, $request->search()),
        ));
    }

    /** The texts of one open question of an application, a page at a time, as JSON: `?question=&page=`. */
    public function texts(ReadSurveyRequest $request, mixed $tenant, string $survey, string $application, ResultsPage $page): JsonResponse
    {
        $seen = $request->survey();

        return response()->json($page->texts($seen, $seen->applications()->findOrFail($application), $request->string('question')->toString()));
    }
}
