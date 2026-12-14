<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Controllers;

use App\Modules\Organization\Actions\ApproveSignupRequest;
use App\Modules\Organization\Actions\ApproveSignupRequests;
use App\Modules\Organization\Actions\RejectSignupRequest;
use App\Modules\Organization\Actions\RejectSignupRequests;
use App\Modules\Organization\Enums\Gender;
use App\Modules\Organization\Enums\SignupMatch;
use App\Modules\Organization\Enums\SignupRequestStatus;
use App\Modules\Organization\Http\Requests\ApproveSignupRequestRequest;
use App\Modules\Organization\Http\Requests\SignupRequestIdsRequest;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Organization\Models\SignupRequest;
use App\Modules\Organization\Support\QrImage;
use App\Modules\Organization\Support\SignupApproved;
use App\Modules\Tenancy\Contracts\CompanyLimits;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\WorkCenters;
use App\Modules\Tenancy\Data\WorkCenterSummary;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

/**
 * RH's inbox of the requests that came by a signup link, in four tabs: to review (`pending`), sent twice (`repeated`, a
 * request that waits apart), `approved` and `rejected`. Those that wait, newest first; those decided, by when. Searched by
 * name or email (accents aside) and by mobile however typed; filtered by the link they came from, which also narrows the
 * counts of the tabs (the search never does). 25 at a time. Each row says what it may repeat and with whom, and whether it
 * can be approved in a batch: its link names an area, it has a job title and it repeats nothing, so the invitation reaches
 * the person without RH filling anything. Whoever manages the organization; a request of another company is a 404.
 */
final readonly class SignupRequestController
{
    private const int PER_PAGE = 25; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array TABS = ['pending', 'repeated', 'approved', 'rejected'];

    private const string DECIDED = 'Esta solicitud ya se revisó.';

    public function __construct(private WorkCenters $workCenters, private CompanyLimits $limits, private CurrentTenant $tenant) {}

    public function index(Request $request): Response
    {
        Gate::authorize('manage-organization');

        $tab = in_array($request->query('tab'), self::TABS, true) ? $request->string('tab')->toString() : 'pending';
        $search = $request->string('q')->trim()->toString();
        $centers = array_column(array_map(fn (WorkCenterSummary $center): array => ['id' => $center->id, 'name' => $center->name], $this->workCenters->all()), 'name', 'id');
        $link = $this->link($request->string('link')->toString());

        $requests = $this->inTab(SignupRequest::query(), $tab)
            ->when($link !== null, fn (Builder $query) => $query->where('signup_link_id', $link?->id))
            ->matching(['name', 'email'], $search, ['mobile'])
            ->with(['link:id,area_id', 'link.area:id,name', 'matchedEmployee:id,name,email,mobile,deactivated_at'])
            ->when(in_array($tab, ['approved', 'rejected'], true), fn (Builder $query) => $query->orderByDesc('decided_at'), fn (Builder $query) => $query->orderByDesc('created_at'))
            ->orderByDesc('id')
            ->paginate(self::PER_PAGE)
            ->withQueryString()
            ->through(fn (SignupRequest $signup): array => $this->row($signup, $centers));

        return Inertia::render('organization/signup-requests', [
            'requests' => $requests,
            'counts' => $this->counts($link),
            'filters' => ['tab' => $tab, 'q' => $search, 'link' => $link === null ? null : ['value' => $link->id, 'label' => $centers[$link->work_center_id] ?? '']],
            'plan_limit' => $this->limits->limit($this->tenant->id(), CompanyLimits::SEATS)?->toArray(),
            'genders' => array_map(fn (Gender $gender): array => ['value' => $gender->value, 'label' => $gender->label()], Gender::cases()),
        ]);
    }

    /**
     * Approves a request with what RH completed, and says how the invitation went: sent, or the link to hand over (once,
     * with its code, its QR and its hours left), or that it did not go out.
     */
    public function approve(ApproveSignupRequestRequest $request, mixed $tenant, string $signupRequest, ApproveSignupRequest $approve): RedirectResponse
    {
        $signup = SignupRequest::query()->findOrFail($signupRequest);
        $approved = $approve->handle($signup, $request->toData(), (int) Auth::id());

        match (true) {
            $approved === null => Inertia::flash('toast', ['type' => 'error', 'message' => self::DECIDED]),
            $approved->invitation === SignupApproved::SENT => Inertia::flash('toast', ['type' => 'success', 'message' => "{$approved->name} ya está en Empleados. Le enviamos su invitación."]),
            $approved->invitation === SignupApproved::HAND_OVER && $approved->url !== null => Inertia::flash('accessLink', [
                'name' => $approved->name,
                'url' => $approved->url,
                'code' => $approved->code,
                'qr' => QrImage::dataUri($approved->url),
                'hours' => $approved->expiresAt === null ? null : (int) ceil(CarbonImmutable::now()->diffInHours($approved->expiresAt)),
            ]),
            default => Inertia::flash('toast', ['type' => 'warning', 'message' => "{$approved->name} ya está en Empleados, pero no pudimos enviar su invitación. Envíala desde Accesos."]),
        };

        return back();
    }

    /**
     * Approves at once the requests RH chose on Por revisar, and says how many invitations are on their way, how many people
     * they cannot reach and how many requests were left for one by one because they changed. All or none for the plan.
     */
    public function approveMany(SignupRequestIdsRequest $request, ApproveSignupRequests $approve): RedirectResponse
    {
        try {
            $done = $approve->handle($request->ids(), (int) Auth::id());
        } catch (ValidationException $exception) {
            Inertia::flash('toast', ['type' => 'error', 'message' => collect($exception->errors())->flatten()->first()]);

            return back();
        }

        $sentences = $done['approved'] === 0 ? [] : [
            trans_choice('Aprobaste :count solicitud.|Aprobaste :count solicitudes.', $done['approved']),
            trans_choice('Estamos enviando :count invitación.|Estamos enviando :count invitaciones.', $done['queued']),
            $done['unreachable'] === 0 ? '' : trans_choice('A :count persona no le llega: crea su enlace en Accesos y entrégaselo.|A :count personas no les llega: crea sus enlaces en Accesos y entrégaselos.', $done['unreachable']),
        ];
        Inertia::flash('toast', [
            'type' => $done['approved'] === 0 ? 'warning' : 'success',
            'message' => $this->sentence([...$sentences, $this->skipped($done['skipped'])]),
        ]);

        return back();
    }

    /** Rejects at once the requests RH chose; nobody is told. Those already decided are counted and left as they are. */
    public function rejectMany(SignupRequestIdsRequest $request, RejectSignupRequests $reject): RedirectResponse
    {
        $done = $reject->handle($request->ids(), (int) Auth::id());
        $sentences = $done['rejected'] === 0 ? [] : [trans_choice('Rechazaste :count solicitud. No le avisamos.|Rechazaste :count solicitudes. No les avisamos.', $done['rejected'])];
        Inertia::flash('toast', [
            'type' => $done['rejected'] === 0 ? 'warning' : 'success',
            'message' => $this->sentence([...$sentences, $this->skipped($done['skipped'])]),
        ]);

        return back();
    }

    /** Rejects a request: the person is told nothing. */
    public function reject(mixed $tenant, string $signupRequest, RejectSignupRequest $reject): RedirectResponse
    {
        Gate::authorize('manage-organization');
        $signup = SignupRequest::query()->findOrFail($signupRequest);

        Inertia::flash('toast', $reject->handle($signup, (int) Auth::id())
            ? ['type' => 'success', 'message' => "Rechazaste la solicitud de {$signup->name}. No le avisamos."]
            : ['type' => 'error', 'message' => self::DECIDED]);

        return back();
    }

    private function skipped(int $skipped): string
    {
        return $skipped === 0 ? '' : trans_choice(':count cambió desde que abriste la lista: revísala una por una.|:count cambiaron desde que abriste la lista: revísalas una por una.', $skipped);
    }

    /** @param  list<string>  $parts */
    private function sentence(array $parts): string
    {
        return implode(' ', array_filter($parts, fn (string $part): bool => $part !== ''));
    }

    /**
     * @param  Builder<SignupRequest>  $query
     * @return Builder<SignupRequest>
     */
    private function inTab(Builder $query, string $tab): Builder
    {
        return match ($tab) {
            'repeated' => $query->where('status', SignupRequestStatus::Pending)->where('duplicate_match', SignupMatch::Repeated),
            'approved' => $query->where('status', SignupRequestStatus::Approved),
            'rejected' => $query->where('status', SignupRequestStatus::Rejected),
            default => $query->awaitingReview(),
        };
    }

    /**
     * How many requests each tab holds, of the whole company or of the link in view.
     *
     * @return array<string, int>
     */
    private function counts(?SignupLink $link): array
    {
        $counts = [];

        foreach (self::TABS as $tab) {
            $counts[$tab] = $this->inTab(SignupRequest::query(), $tab)->when($link !== null, fn (Builder $query) => $query->where('signup_link_id', $link?->id))->count();
        }

        return $counts;
    }

    private function link(string $id): ?SignupLink
    {
        return Str::isUuid($id) ? SignupLink::query()->find($id) : null;
    }

    /**
     * @param  array<string, string>  $centers
     * @return array<string, mixed>
     */
    private function row(SignupRequest $signup, array $centers): array
    {
        $area = $signup->link?->area?->name;

        return [
            'id' => $signup->id,
            'name' => $signup->name,
            'email' => $signup->email,
            'mobile' => $signup->mobile,
            'gender' => $signup->gender->value,
            'gender_label' => $signup->gender->label(),
            'job_title' => $signup->job_title,
            'work_center' => $centers[$signup->work_center_id] ?? '',
            'area' => $area,
            'link_id' => $signup->signup_link_id,
            'sent_at' => $signup->created_at->toIso8601String(),
            'status' => $signup->status->value,
            'decided_at' => $signup->decided_at?->toIso8601String(),
            'notice' => $this->notice($signup),
            'batchable' => $signup->batchable(),
        ];
    }

    /** @return array{kind: string, field: string|null, name: string|null, deactivated: bool}|null */
    private function notice(SignupRequest $signup): ?array
    {
        if ($signup->duplicate_match === null) {
            return null;
        }

        $person = $signup->matchedEmployee;
        $field = match (true) {
            $person === null => null,
            $signup->duplicate_match === SignupMatch::Exists => 'email',
            $person->mobile !== null && $person->mobile === $signup->mobile => 'mobile',
            default => 'name',
        };

        return ['kind' => $signup->duplicate_match->value, 'field' => $field, 'name' => $person?->name, 'deactivated' => $person?->deactivated_at !== null];
    }
}
