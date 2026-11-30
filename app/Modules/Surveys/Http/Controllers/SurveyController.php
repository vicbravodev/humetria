<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\ChangeMode;
use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Actions\DuplicateSurvey;
use App\Modules\Surveys\Http\Requests\ChangeModeRequest;
use App\Modules\Surveys\Http\Requests\DuplicateSurveyRequest;
use App\Modules\Surveys\Http\Requests\ListSurveysRequest;
use App\Modules\Surveys\Http\Requests\StoreSurveyRequest;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\SurveyPages;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The surveys of the company in the URL: the ones the person sees, and the changes to one. */
final class SurveyController extends Controller
{
    public function index(ListSurveysRequest $request, SurveyPages $pages): Response
    {
        $user = $request->user() ?? abort(403);

        return Inertia::render('surveys/index', [
            ...$pages->index($user, $request->tab(), $request->search()),
            'can' => ['manage' => $user->can('manage-surveys')],
        ]);
    }

    public function show(Request $request, mixed $tenant, string $survey, SurveyPages $pages): Response
    {
        return Inertia::render('surveys/show', $pages->show($request->user() ?? abort(403), $survey, $request->string('status')->toString()));
    }

    public function store(StoreSurveyRequest $request, mixed $tenant, CreateSurvey $create): RedirectResponse
    {
        $survey = $create->handle($request->name(), $request->mode(), $request->user()->id ?? abort(403), $request->template());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta creada.']);

        return self::toBuilder($tenant, $survey);
    }

    public function duplicate(DuplicateSurveyRequest $request, mixed $tenant, DuplicateSurvey $duplicate): RedirectResponse
    {
        $copy = $duplicate->handle($request->survey(), $request->name(), $request->mode(), $request->user()->id ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta duplicada.']);

        return self::toBuilder($tenant, $copy);
    }

    public function mode(ChangeModeRequest $request, mixed $tenant, ChangeMode $change): RedirectResponse
    {
        $change->handle($request->survey(), $request->mode());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modo cambiado.']);

        return to_route('tenant.surveys.show', [$tenant, $request->survey()->id, ...$request->detailTab()]);
    }

    /** The builder of the only version of a survey just made. */
    private static function toBuilder(mixed $tenant, Survey $survey): RedirectResponse
    {
        return to_route('tenant.surveys.builder', [$tenant, $survey->id, $survey->versions()->value('id')]);
    }
}
