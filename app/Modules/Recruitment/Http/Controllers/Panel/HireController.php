<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Controllers\Panel;

use App\Modules\Recruitment\Actions\HireApplicant;
use App\Modules\Recruitment\Http\Requests\HireRequest;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Vacancy;
use Illuminate\Http\RedirectResponse;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use LogicException;

/** «Contratar» from the candidate's page: what came of it, said to RH; without a seat or with an email taken, why not. */
final readonly class HireController
{
    public function store(HireRequest $request, mixed $tenant, string $application, HireApplicant $hire): RedirectResponse
    {
        $model = $request->application();
        $result = $hire->handle($model, $request->userId(), $request->gender(), $request->area());
        $name = Candidate::query()->findOrFail($model->candidate_id, ['id', 'name'])->name;
        $title = Vacancy::query()->findOrFail($model->vacancy_id, ['id', 'title'])->title;

        $message = match ($result->status) {
            'hired' => "{$name} ya es parte de la empresa; le enviamos su invitación al portal.",
            'rehired' => "{$name} volvió a la empresa; le enviamos su invitación al portal.",
            'moved' => "{$name} cambió de puesto a {$title}.",
            'no_seats' => throw ValidationException::withMessages(['hire' => 'Tu plan no tiene lugares; amplíalo para contratar.']),
            'email_taken' => throw ValidationException::withMessages(['hire' => 'Esta persona ya es empleada; regístrala como movimiento interno.']),
            // The person tied to the candidate came back or left Personas between the page and the click.
            'already_employed', 'unknown_employee' => throw ValidationException::withMessages(['hire' => 'La persona ligada a esta candidatura cambió en Personas; vuelve a abrir su ficha e inténtalo de nuevo.']),
            default => throw new LogicException("Unknown hire status {$result->status}."),
        };

        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
