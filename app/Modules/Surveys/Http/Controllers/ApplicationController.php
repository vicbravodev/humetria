<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Actions\CreateApplication;
use App\Modules\Surveys\Actions\ExtendApplication;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\RemindPending;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Http\Requests\ExtendApplicationRequest;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\StoreApplicationRequest;
use App\Modules\Surveys\Http\Requests\SuggestFieldValuesRequest;
use App\Modules\Surveys\Support\ApplicationPages;
use App\Modules\Surveys\Support\FieldSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Inertia\Inertia;
use Inertia\Response;

/** The applications of a survey: the form of a new one, the page of each and the changes to it. */
final class ApplicationController extends Controller
{
    /** The form of a new application of a survey the person manages. */
    public function create(ManageSurveyRequest $request, ApplicationPages $pages): Response
    {
        return Inertia::render('surveys/new-application', $pages->create($request->survey()));
    }

    /** The page of an application of a survey the person sees. */
    public function show(Request $request, mixed $tenant, string $survey, string $application, ApplicationPages $pages): Response
    {
        return Inertia::render('surveys/application', $pages->show($request->user() ?? abort(403), $tenant, $survey, $application));
    }

    public function store(StoreApplicationRequest $request, CreateApplication $create): RedirectResponse
    {
        $create->handle(
            $request->survey()->versions()->orderByDesc('number')->firstOrFail(),
            $request->name(),
            $request->entry(),
            $request->opensOn(),
            $request->closesOn(),
            $request->fieldValues(),
            $request->audience(),
            $request->expectedCount(),
        );
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aplicación creada.']);

        return back();
    }

    public function launch(ManageSurveyRequest $request, mixed $tenant, string $survey, string $application, LaunchApplication $launch): RedirectResponse
    {
        $launched = $launch->handle($request->survey()->applications()->findOrFail($application));
        Inertia::flash('toast', ['type' => 'success', 'message' => $launched->status === ApplicationStatus::Open ? 'Aplicación abierta.' : 'Aplicación programada.']);

        return back();
    }

    public function close(ManageSurveyRequest $request, mixed $tenant, string $survey, string $application, CloseApplication $close): RedirectResponse
    {
        $close->handle($request->survey()->applications()->findOrFail($application));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Aplicación cerrada.']);

        return back();
    }

    public function extend(ExtendApplicationRequest $request, mixed $tenant, string $survey, string $application, ExtendApplication $extend): RedirectResponse
    {
        $extend->handle($request->survey()->applications()->findOrFail($application), $request->closesOn());
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Fecha de cierre extendida.']);

        return back();
    }

    public function remind(ManageSurveyRequest $request, mixed $tenant, string $survey, string $application, RemindPending $remind): RedirectResponse
    {
        $queued = $remind->handle($request->survey()->applications()->findOrFail($application));
        Inertia::flash('toast', ['type' => 'success', 'message' => $queued === 1 ? 'Recordatorio en camino a 1 persona.' : "Recordatorio en camino a {$queued} personas."]);

        return back();
    }

    /** The values a field already took in this survey, as options of a field that searches the server. */
    public function suggest(SuggestFieldValuesRequest $request, mixed $tenant, string $survey, string $field): JsonResponse
    {
        $values = FieldSuggestions::for($request->survey(), $field, $request->typed());

        return response()->json(array_map(fn (string $value): array => ['value' => $value, 'label' => $value], $values));
    }
}
