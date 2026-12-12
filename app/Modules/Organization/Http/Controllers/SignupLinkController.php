<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Messaging\Contracts\WorkerInviteChannel;
use App\Modules\Organization\Actions\CloseSignupLink;
use App\Modules\Organization\Actions\CreateSignupLink;
use App\Modules\Organization\Actions\PauseSignupLink;
use App\Modules\Organization\Actions\RenewSignupLink;
use App\Modules\Organization\Actions\ResumeSignupLink;
use App\Modules\Organization\Enums\SignupLinkStatus;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Http\Requests\SignupLinkRequest;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * «Enlaces de alta»: the address (and QR) each work center shares so its people ask to be registered themselves, for those
 * who manage the organization. A live link is open or paused; past its date it is shown as expired until renewed or closed.
 */
final class SignupLinkController extends Controller
{
    public const int PER_PAGE = 25;

    public function __construct(private readonly WorkCenters $workCenters) {}

    public function index(CurrentTenant $tenant, WorkerInviteChannel $invites): Response
    {
        Gate::authorize('manage-organization');

        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->workCenters->all()), 'name', 'id');
        $count = fn (SignupRequestStatus $status) => fn (Builder $requests) => $requests->where('signup_requests.status', $status->value);
        $waiting = function (Builder $requests): void {
            SignupRequest::keepAwaitingReview($requests);
        };
        $number = fn (mixed $value): int => is_int($value) ? $value : 0;

        $links = SignupLink::query()
            ->whereNull('closed_at')
            ->with('area:id,name')
            ->withCount(['requests as pending' => $waiting, 'requests as approved' => $count(SignupRequestStatus::Approved)])
            // What runs out first, first.
            ->orderBy('expires_at')
            ->orderBy('id')
            ->paginate(self::PER_PAGE)
            ->through(fn (SignupLink $link): array => [
                'id' => $link->id,
                'work_center' => $centers[$link->work_center_id] ?? '',
                'area' => $link->area?->name,
                'status' => $link->expired() ? 'expired' : $link->status->value,
                'status_label' => $link->expired() ? 'Vencido' : $link->status->label(),
                'paused' => $link->status === SignupLinkStatus::Paused,
                'expires_on' => $link->expires_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
                'url' => $link->address(),
                'keyword' => $link->keyword,
                'pending' => $number($link->getAttributeValue('pending')),
                'approved' => $number($link->getAttributeValue('approved')),
            ]);

        return Inertia::render('organization/signup-links', [
            'links' => $links,
            'pending' => $this->pending($centers),
            'days' => CreateSignupLink::DAYS,
            'invites_by_whatsapp' => $invites->byWhatsApp($tenant->id()),
        ]);
    }

    public function store(SignupLinkRequest $request, CreateSignupLink $create): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $create->handle($request->string('work_center_id')->toString(), $request->areaId(), $request->keyword(), $request->user()?->id);

        return $this->done('Enlace creado.');
    }

    // The $tenant parameters receive the company Tenancy resolved from the URL; they are only there to keep the route
    // parameters in order. A link is found in the company only: another company's is the same 404 as one that does not exist.

    public function pause(mixed $tenant, string $link, PauseSignupLink $pause): RedirectResponse
    {
        Gate::authorize('manage-organization');
        abort_unless($pause->handle(SignupLink::query()->findOrFail($link)), 409);

        return $this->done('Enlace pausado.');
    }

    public function resume(mixed $tenant, string $link, ResumeSignupLink $resume): RedirectResponse
    {
        Gate::authorize('manage-organization');
        abort_unless($resume->handle(SignupLink::query()->findOrFail($link)), 409);

        return $this->done('Enlace reanudado.');
    }

    public function close(mixed $tenant, string $link, CloseSignupLink $close): RedirectResponse
    {
        Gate::authorize('manage-organization');
        abort_unless($close->handle(SignupLink::query()->findOrFail($link)), 409);

        return $this->done('Enlace cerrado. Ya no recibe registros.');
    }

    public function renew(mixed $tenant, string $link, RenewSignupLink $renew): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $signupLink = SignupLink::query()->findOrFail($link);
        abort_unless($renew->handle($signupLink), 409);

        $signupLink->refresh();
        $until = $signupLink->expires_at->setTimezone(config()->string('app.display_timezone'))->isoFormat('D [de] MMMM');

        return $this->done("Enlace renovado hasta el {$until}.");
    }

    /**
     * What waits for review in the whole company (a request sent twice aside), and where: the sentence above the list.
     *
     * @param  array<string, string>  $centers
     * @return array{total: int, centers: list<array{name: string, count: int}>}
     */
    private function pending(array $centers): array
    {
        $counts = SignupRequest::query()
            ->awaitingReview()
            ->toBase()
            ->groupBy('work_center_id')
            ->selectRaw('work_center_id, count(*) as total')
            ->pluck('total', 'work_center_id');

        $rows = [];

        foreach ($counts as $centerId => $total) {
            $rows[] = ['name' => $centers[$centerId] ?? '', 'count' => is_int($total) ? $total : 0];
        }

        usort($rows, fn (array $a, array $b): int => [$b['count'], $a['name']] <=> [$a['count'], $b['name']]);

        return ['total' => array_sum(array_column($rows, 'count')), 'centers' => $rows];
    }

    private function done(string $message): RedirectResponse
    {
        Inertia::flash('toast', ['type' => 'success', 'message' => $message]);

        return back();
    }
}
