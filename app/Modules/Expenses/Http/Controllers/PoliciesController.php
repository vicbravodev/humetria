<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\DeletePolicy;
use App\Modules\Expenses\Actions\SavePolicy;
use App\Modules\Expenses\Http\Requests\PolicyRequest;
use App\Modules\Expenses\Support\PolicyPages;
use App\Modules\Organization\Contracts\JobGrades;
use App\Modules\Organization\Data\JobGradeData;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The policies of expenses, for whoever manages Gastos: added and changed with their caps, and deleted
 * (those of a staff group or a job grade; the general one, never); the job grades are looked up on
 * the server, as many as the company has. One of another company is a 404.
 */
final class PoliciesController extends Controller
{
    public const int OPTIONS_LIMIT = 20;

    public function index(PolicyPages $pages): Response
    {
        Gate::authorize('manage-expenses');

        return Inertia::render('expenses/policies', $pages->index());
    }

    public function store(PolicyRequest $request, SavePolicy $save): RedirectResponse
    {
        $save->handle($request->name(), $request->scope(), $request->staffGroup(), $request->jobGradeId(), $request->noInvoiceCapCents(), $request->caps(), $request->acceptUpToCap(), noInvoiceRequestCapCents: $request->noInvoiceRequestCapCents());

        return $this->done('Política agregada.');
    }

    public function update(PolicyRequest $request, mixed $tenant, string $policy, SavePolicy $save): RedirectResponse
    {
        $save->handle($request->name(), $request->scope(), $request->staffGroup(), $request->jobGradeId(), $request->noInvoiceCapCents(), $request->caps(), $request->acceptUpToCap(), $policy, $request->noInvoiceRequestCapCents());

        return $this->done('Política guardada. Aplica a las partidas que se capturen desde ahora.');
    }

    public function destroy(mixed $tenant, string $policy, DeletePolicy $delete): RedirectResponse
    {
        Gate::authorize('manage-expenses');
        $delete->handle($policy);

        return $this->done('Política borrada. Su gente sigue la regla general desde ahora.');
    }

    /**
     * The categories and levels that have what was typed, for the field that picks the grade of a policy.
     *
     * @return list<array{value: string, label: string}>
     */
    public function grades(Request $request, JobGrades $jobGrades): array
    {
        Gate::authorize('manage-expenses');

        return array_values(array_map(
            fn (JobGradeData $grade): array => ['value' => $grade->id, 'label' => "{$grade->category} · {$grade->level}"],
            $jobGrades->page($request->string('q')->trim()->limit(100, '')->toString(), self::OPTIONS_LIMIT)->items(),
        ));
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
