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

    public function store(StoreSurveyRequest $request, CreateSurvey $create): RedirectResponse
    {
        $create->handle($request->name(), $request->mode(), $request->user()->id ?? abort(403), $request->template());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta creada.']);

        return back();
    }

    public function duplicate(DuplicateSurveyRequest $request, DuplicateSurvey $duplicate): RedirectResponse
    {
        $duplicate->handle($request->survey(), $request->name(), $request->mode(), $request->user()->id ?? abort(403));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Encuesta duplicada.']);

        return back();
    }

    public function mode(ChangeModeRequest $request, ChangeMode $change): RedirectResponse
    {
        $change->handle($request->survey(), $request->mode());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Modo cambiado.']);

        return back();
    }
}
