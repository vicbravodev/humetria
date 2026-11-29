<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\ChangeMode;
use App\Modules\Surveys\Actions\CreateSurvey;
use App\Modules\Surveys\Actions\DuplicateSurvey;
use App\Modules\Surveys\Http\Requests\ChangeModeRequest;
use App\Modules\Surveys\Http\Requests\DuplicateSurveyRequest;
use App\Modules\Surveys\Http\Requests\StoreSurveyRequest;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;

/** The surveys of the company in the URL. Its pages come with the builder; until then each change sends back. */
final class SurveyController extends Controller
{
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
