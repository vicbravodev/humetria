<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Expenses\Actions\SaveApproverOverride;
use App\Modules\Expenses\Actions\SaveCenters;
use App\Modules\Expenses\Actions\SaveSettings;
use App\Modules\Expenses\Http\Requests\ApproverRequest;
use App\Modules\Expenses\Http\Requests\CenterRequest;
use App\Modules\Expenses\Http\Requests\RemoveApproverRequest;
use App\Modules\Expenses\Http\Requests\SettingsRequest;
use App\Modules\Expenses\Models\ExpenseCenter;
use App\Modules\Expenses\Support\SettingsPages;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Organization\Data\RosterEntry;
use App\Modules\Organization\Data\RosterQuery;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * What whoever manages Gastos sets: the rules of the company, the work centers where it is on and who approves for a
 * person when the org chart does not say it. A center of another company is a 404.
 */
final class SettingsController extends Controller
{
    private const int OPTIONS_LIMIT = 20;

    public function show(Request $request, SettingsPages $pages): Response
    {
        Gate::authorize('manage-expenses');

        return Inertia::render('expenses/settings', $pages->show($request->string('tab')->toString()));
    }

    public function update(SettingsRequest $request, SaveSettings $save): RedirectResponse
    {
        $save->handle($request->approvalLevels(), $request->thresholdCents(), $request->escalationBusinessDays(), $request->proofBusinessDays(), $request->blockOpenAdvances(), $request->isrCapWarnings(), $request->undoDays());

        return $this->done('Ajustes guardados.');
    }

    public function updateCenter(CenterRequest $request, mixed $tenant, string $workCenter, WorkCenters $centers, SaveCenters $save): RedirectResponse
    {
        $on = ExpenseCenter::workCenterIds();
        $enabled = $request->enabled();

        // Off works for a center archived since; on, only for one in use. Neither for one of another company.
        if (($enabled ? $centers->findActive($workCenter) : $centers->profile($workCenter)) === null) {
            abort(404);
        }

        $save->handle($enabled ? [...$on, $workCenter] : array_values(array_diff($on, [$workCenter])));

        return $this->done($enabled ? 'Gastos activo en el centro.' : 'Gastos apagado en el centro. Su gente ya no puede pedir anticipos ni reembolsos.');
    }

    public function updateApprover(ApproverRequest $request, SaveApproverOverride $save): RedirectResponse
    {
        $save->handle($request->employeeId(), $request->approverId());

        return $this->done('Aprobador guardado.');
    }

    public function removeApprover(RemoveApproverRequest $request, SaveApproverOverride $save): RedirectResponse
    {
        $save->handle($request->employeeId(), null);

        return $this->done('La persona vuelve a seguir su organigrama.');
    }

    /**
     * The active people whose name or number has what was typed, for the approver fields.
     *
     * @return list<array{value: string, label: string}>
     */
    public function people(Request $request, Roster $roster): array
    {
        Gate::authorize('manage-expenses');
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $found = array_filter($roster->page(new RosterQuery(search: $search), self::OPTIONS_LIMIT)->items(), fn (RosterEntry $person): bool => $person->active);

        return array_values(array_map(fn (RosterEntry $person): array => ['value' => $person->id, 'label' => $person->name], $found));
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
