<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Contracts\EvaluationSchedule;
use App\Modules\Campaigns\Data\EvaluationStanding;
use App\Modules\Instruments\Contracts\Nom035Guides;
use App\Modules\Organization\Contracts\Headcount;
use App\Modules\Tenancy\Actions\ArchiveWorkCenter;
use App\Modules\Tenancy\Actions\CreateWorkCenter;
use App\Modules\Tenancy\Actions\ListWorkCenters;
use App\Modules\Tenancy\Actions\RestoreWorkCenter;
use App\Modules\Tenancy\Actions\UpdateWorkCenter;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Enums\MexicanState;
use App\Modules\Tenancy\Http\Requests\WorkCenterRequest;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\WorkCenter;
use App\Modules\Tenancy\Support\DisplayDate;
use App\Modules\Tenancy\Support\MexicanTimezones;
use Carbon\CarbonImmutable;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The work centers of the company in the URL. ResolveTenant has already let only its members in.
 */
final class WorkCenterController extends Controller
{
    /** The areas a card shows; the rest are only counted. */
    private const int AREAS_SHOWN = 5;

    public function __construct(
        private readonly Headcount $headcount,
        private readonly Nom035Guides $guides,
        private readonly EvaluationSchedule $schedule,
        private readonly CompanyLimits $limits,
        private readonly CurrentTenant $currentTenant,
    ) {}

    public function index(Request $request, Tenant $tenant, ListWorkCenters $listWorkCenters): Response
    {
        $headcount = $this->headcount->byWorkCenter();

        $showArchived = $request->boolean('archived');
        $archived = WorkCenter::query()->whereNotNull('archived_at')->count();
        $search = $request->string('q')->trim()->limit(100, '')->toString();
        $workCenters = $listWorkCenters->handle($showArchived, $search);
        $ids = array_values(array_map(fn (WorkCenter $workCenter): string => $workCenter->id, $workCenters->items()));
        $areas = $this->headcount->areasByWorkCenter($ids);
        $standings = $this->schedule->forWorkCenters($ids, withAnswers: true);

        return Inertia::render('tenancy/work-centers', [
            'view' => $showArchived ? 'archived' : 'active',
            'search' => $search,
            // What the plan covers and how much of it the company uses; null for a company without a plan.
            'plan_limit' => $this->limits->limit($this->currentTenant->id(), CompanyLimits::CENTERS)?->toArray(),
            'counts' => ['active' => WorkCenter::query()->count() - $archived, 'archived' => $archived],
            'workCenters' => $workCenters->through(fn (WorkCenter $workCenter): array => [
                ...$this->row($workCenter, $headcount[$workCenter->id] ?? 0),
                'areas' => array_slice($areas[$workCenter->id] ?? [], 0, self::AREAS_SHOWN),
                'more_areas' => max(0, count($areas[$workCenter->id] ?? []) - self::AREAS_SHOWN),
                'evaluation' => $this->evaluation($standings[$workCenter->id] ?? null, $workCenter->id, $headcount[$workCenter->id] ?? 0),
            ]),
            'states' => collect(MexicanState::cases())
                ->map(fn (MexicanState $state): array => ['value' => $state->value, 'label' => $state->label()])
                ->sortBy('label')
                ->values()
                ->all(),
            'timezones' => MexicanTimezones::options(CarbonImmutable::now()),
            'timezoneRules' => MexicanTimezones::rules(),
            // The one a center without its own uses (Datos legales), for its form to say so.
            'companyEmployerRegistration' => $tenant->employer_registration,
        ]);
    }

    public function store(WorkCenterRequest $request, Tenant $tenant, CreateWorkCenter $createWorkCenter): RedirectResponse
    {
        $this->authorizeChanges();

        $createWorkCenter->handle($request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Centro de trabajo dado de alta.']);

        return redirect()->route('tenant.work-centers.index', $tenant);
    }

    public function update(WorkCenterRequest $request, Tenant $tenant, string $workCenter, UpdateWorkCenter $updateWorkCenter): RedirectResponse
    {
        $this->authorizeChanges();

        $updateWorkCenter->handle($this->find($workCenter, archived: false), $request->toData());

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Centro de trabajo actualizado.']);

        return redirect()->route('tenant.work-centers.index', $tenant);
    }

    public function archive(Tenant $tenant, string $workCenter, ArchiveWorkCenter $archiveWorkCenter): RedirectResponse
    {
        $this->authorizeChanges();

        $archiveWorkCenter->handle($this->find($workCenter, archived: false));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Centro de trabajo archivado.']);

        return redirect()->route('tenant.work-centers.index', $tenant);
    }

    public function restore(Tenant $tenant, string $workCenter, RestoreWorkCenter $restoreWorkCenter): RedirectResponse
    {
        $this->authorizeChanges();

        $restoreWorkCenter->handle($this->find($workCenter, archived: true));

        Inertia::flash('toast', ['type' => 'success', 'message' => 'Centro de trabajo restaurado.']);

        return redirect()->route('tenant.work-centers.index', $tenant);
    }

    /** Every role sees the work centers; only those who manage the organization change them. */
    private function authorizeChanges(): void
    {
        Gate::authorize('manage-organization');
    }

    /**
     * Looked up here, not by route model binding: binding runs before ResolveTenant, when the company scope cannot
     * be applied yet. Another company's work center is not found, the same 404 as one that does not exist.
     * One that is not in the expected state is a 409: archived ones are not edited nor archived again.
     */
    private function find(string $id, bool $archived): WorkCenter
    {
        $workCenter = WorkCenter::query()->findOrFail($id);

        abort_if(($workCenter->archived_at !== null) !== $archived, 409);

        return $workCenter;
    }

    /**
     * Where the center stands with its evaluations; one in force that the center outgrew says which guide it owes today
     * (criterio C-58).
     *
     * @return array<string, string|int|null>|null
     */
    private function evaluation(?EvaluationStanding $standing, string $workCenterId, int $employees): ?array
    {
        if ($standing === null) {
            return null;
        }

        $outgrown = $standing->state === 'due' ? $this->guides->outgrown($standing->instruments, $employees, $workCenterId) : null;

        return [
            'state' => $standing->state,
            'day' => $standing->day,
            'answered' => $standing->answered,
            'target' => $standing->target,
            ...($outgrown === null ? [] : ['outgrown' => $outgrown]),
        ];
    }

    /**
     * @return array<string, string|int|list<string>|null>
     */
    private function row(WorkCenter $workCenter, int $employees): array
    {
        return [
            'id' => $workCenter->id,
            'name' => $workCenter->name,
            'street' => $workCenter->street,
            'exterior_number' => $workCenter->exterior_number,
            'interior_number' => $workCenter->interior_number,
            'neighborhood' => $workCenter->neighborhood,
            'postal_code' => $workCenter->postal_code,
            'municipality' => $workCenter->municipality,
            'state' => $workCenter->state->value,
            'main_activity' => $workCenter->main_activity,
            'timezone' => $workCenter->timezone,
            'timezone_label' => MexicanTimezones::label($workCenter->timezone, CarbonImmutable::now()),
            'address' => $workCenter->address(),
            'archived_on' => $workCenter->archived_at === null ? null : DisplayDate::day($workCenter->archived_at),
            'employees' => $employees,
            'guides' => $this->guides->for($employees, $workCenter->id),
            'employer_registration' => $workCenter->employer_registration,
        ];
    }
}
