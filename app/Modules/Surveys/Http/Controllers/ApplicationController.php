<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Surveys\Actions\CloseApplication;
use App\Modules\Surveys\Actions\CreateApplication;
use App\Modules\Surveys\Actions\DeleteDraftApplication;
use App\Modules\Surveys\Actions\ExtendApplication;
use App\Modules\Surveys\Actions\LaunchApplication;
use App\Modules\Surveys\Actions\RemindPending;
use App\Modules\Surveys\Actions\UpdateDraftApplication;
use App\Modules\Surveys\Enums\ApplicationStatus;
use App\Modules\Surveys\Http\Requests\AudienceCountRequest;
use App\Modules\Surveys\Http\Requests\ExtendApplicationRequest;
use App\Modules\Surveys\Http\Requests\ManageSurveyRequest;
use App\Modules\Surveys\Http\Requests\StoreApplicationRequest;
use App\Modules\Surveys\Http\Requests\SuggestFieldValuesRequest;
use App\Modules\Surveys\Models\Application;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\ApplicationAudience;
use App\Modules\Surveys\Support\ApplicationPages;
use App\Modules\Surveys\Support\FieldSuggestions;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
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

    /**
     * Makes the application and, when asked, launches it in the same transaction: one that cannot launch leaves no draft
     * behind, and its form shows why. The survey and its version are locked first, as launching locks them.
     */
    public function store(StoreApplicationRequest $request, mixed $tenant, CreateApplication $create, LaunchApplication $launch): RedirectResponse
    {
        $application = DB::transaction(function () use ($request, $create, $launch): Application {
            // The order LaunchApplication and SaveDraft keep (survey, version, application): two at once wait, never deadlock.
            $survey = Survey::query()->lockForUpdate()->findOrFail($request->survey()->id);
            $application = $create->handle(
                $survey->versions()->orderByDesc('number')->lockForUpdate()->firstOrFail(),
                $request->name(),
                $request->entry(),
                $request->opensOn(),
                $request->closesOn(),
                $request->fieldValues(),
                $request->audience(),
                $request->expectedCount(),
            );

            return $request->launch() ? $launch->handle($application) : $application;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => self::savedMessage($application)]);

        return to_route('tenant.surveys.applications.show', [$tenant, $application->survey_id, $application->id]);
    }

    /** The same form as a new application, filled in with what a draft keeps; one that launched is a 404. */
    public function edit(ManageSurveyRequest $request, mixed $tenant, string $survey, string $application, ApplicationPages $pages): Response
    {
        return Inertia::render('surveys/new-application', $pages->edit($request->survey(), $application));
    }

    /** Changes a draft and, when asked, launches it in the same transaction, locked in the order launching keeps. */
    public function update(StoreApplicationRequest $request, mixed $tenant, string $survey, string $application, UpdateDraftApplication $update, LaunchApplication $launch): RedirectResponse
    {
        $draft = $request->survey()->applications()->findOrFail($application);
        $changed = DB::transaction(function () use ($request, $draft, $update, $launch): Application {
            Survey::query()->lockForUpdate()->findOrFail($draft->survey_id);
            $changed = $update->handle($draft, $request->name(), $request->entry(), $request->opensOn(), $request->closesOn(), $request->fieldValues(), $request->audience(), $request->expectedCount());

            return $request->launch() ? $launch->handle($changed) : $changed;
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => self::savedMessage($changed)]);

        return to_route('tenant.surveys.applications.show', [$tenant, $changed->survey_id, $changed->id]);
    }

    public function destroy(ManageSurveyRequest $request, mixed $tenant, string $survey, string $application, DeleteDraftApplication $delete): RedirectResponse
    {
        $draft = $request->survey()->applications()->findOrFail($application);
        DB::transaction(function () use ($draft, $delete): void {
            Survey::query()->lockForUpdate()->findOrFail($draft->survey_id);
            $delete->handle($draft);
        });
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Borrador eliminado.']);

        return to_route('tenant.surveys.show', [$tenant, $draft->survey_id]);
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

    /** How many active people a roster of the chosen centers and areas would invite: a count, never who. */
    public function audience(AudienceCountRequest $request, ApplicationAudience $audience): JsonResponse
    {
        return response()->json(['people' => count($audience->people($request->audience()))]);
    }

    /** The values a field already took in this survey, as options of a field that searches the server. */
    public function suggest(SuggestFieldValuesRequest $request, mixed $tenant, string $survey, string $field): JsonResponse
    {
        $values = FieldSuggestions::for($request->survey(), $field, $request->typed());

        return response()->json(array_map(fn (string $value): array => ['value' => $value, 'label' => $value], $values));
    }

    private static function savedMessage(Application $application): string
    {
        return match ($application->status) {
            ApplicationStatus::Open => 'Aplicación abierta.',
            ApplicationStatus::Scheduled => 'Aplicación programada.',
            default => 'Borrador guardado.',
        };
    }
}
