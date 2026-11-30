<?php

declare(strict_types=1);

namespace App\Modules\Campaigns\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Campaigns\Actions\CreateEvaluationDraft;
use App\Modules\Campaigns\Actions\DeleteDraft;
use App\Modules\Campaigns\Data\PeopleFilter;
use App\Modules\Campaigns\Enums\CampaignKind;
use App\Modules\Campaigns\Enums\CampaignStatus;
use App\Modules\Campaigns\Enums\Standing;
use App\Modules\Campaigns\Http\Requests\CreateEvaluationRequest;
use App\Modules\Campaigns\Models\Campaign;
use App\Modules\Campaigns\Support\CampaignPages;
use App\Modules\Tenancy\Contracts\GroupMinimums;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The NOM-035 evaluations of the company in the URL. Every role follows them; only those who manage campaigns change
 * them.
 */
final class CampaignController extends Controller
{
    public function __construct(private readonly CampaignPages $pages) {}

    public function index(Request $request): Response
    {
        return Inertia::render('campaigns/index', $this->pages->index($request->string('tab')->toString()));
    }

    /**
     * The new evaluation's own page (pantalla NOM035-Nueva): the work center, then its guides. From a work center's card
     * (`work_center`) it opens at the second step; one archived, unknown or of another company opens at the first.
     */
    public function create(Request $request, GroupMinimums $groupMinimums): Response
    {
        Gate::authorize('manage-campaigns');
        $chosen = $request->string('work_center')->toString();

        return Inertia::render('campaigns/create', [
            'workCenter' => Str::isUuid($chosen) ? $this->pages->candidate($chosen) : null,
            'minGroup' => $groupMinimums->current(),
            // The work center chosen at the first step, asked for by that step alone.
            'candidate' => Inertia::optional(fn (): ?array => $this->pages->candidate($request->string('evaluate')->toString())),
        ]);
    }

    public function store(CreateEvaluationRequest $request, mixed $tenant, CreateEvaluationDraft $createDraft): RedirectResponse
    {
        Gate::authorize('manage-campaigns');
        $user = $request->user();
        abort_if($user === null, 403);

        $campaign = $createDraft->handle($request->workCenterId(), $request->population(), $user->id);
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Borrador de evaluación creado.']);

        return redirect()->route('tenant.campaigns.show', [$tenant, $campaign->id]);
    }

    public function show(Request $request, mixed $tenant, string $campaign): Response
    {
        $found = self::find($campaign);

        return Inertia::render('campaigns/show', $this->pages->show($found, $request->user()?->can('manage-campaigns') ?? false, self::peopleFilter($request, $found)));
    }

    /**
     * The people filter from the query string: pending people of the guide that measures the campaign by default
     * (`guide=all`: every guide), and anything unknown left out.
     */
    public static function peopleFilter(Request $request, Campaign $campaign): PeopleFilter
    {
        $status = $request->string('status')->toString();
        $guide = $request->string('guide')->toString();
        $area = $request->string('area')->toString();

        return new PeopleFilter(
            standing: $status === 'all' ? null : Standing::tryFrom($status) ?? Standing::Pending,
            guide: $guide === 'all' ? null : (in_array($guide, $campaign->instruments, true) ? $guide : $campaign->measuringGuide()),
            areaId: Str::isUuid($area) ? $area : null,
            search: $request->string('q')->trim()->limit(100, '')->toString(),
        );
    }

    public function destroy(mixed $tenant, string $campaign, DeleteDraft $deleteDraft): RedirectResponse
    {
        Gate::authorize('manage-campaigns');
        $deleteDraft->handle(self::find($campaign, CampaignStatus::Draft));
        Inertia::flash('toast', ['type' => 'success', 'message' => 'Borrador eliminado.']);

        return redirect()->route('tenant.campaigns.index', $tenant);
    }

    /**
     * Looked up here, not by route model binding: binding runs before ResolveTenant, when the company scope cannot be
     * applied yet. Another company's campaign is not found, the same 404 as one that does not exist; one that is not
     * in the expected state is a 409.
     */
    public static function find(string $id, ?CampaignStatus $status = null): Campaign
    {
        $campaign = Campaign::query()->whereIn('kind', CampaignKind::nom035())->findOrFail($id);
        abort_if($status !== null && $campaign->status !== $status, 409);

        return $campaign;
    }
}
