<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Contracts\PendingWork;
use App\Data\PendingItem;
use App\Models\User;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\RequisitionStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use stdClass;
use UnexpectedValueException;

/**
 * What waits in Reclutamiento, each kind for whoever may resolve it: the requisitions to approve, the offers to approve and
 * the requests of personal data (ARCO) still owed within DUE_SOON_DAYS of their deadline. What falls due first, then the
 * oldest. A blocked candidate is never named in the requests of personal data, as in Privacidad.
 */
final readonly class RecruitmentPendingWork implements PendingWork
{
    /**
     * What each kind asks of the person: to resolve it and to open the page its row leads to. The requisitions and the offers
     * are seen by whoever sees Reclutamiento; Privacidad asks only its own permission.
     */
    private const array PERMISSIONS = [
        'requisitions' => ['view-recruitment', 'approve-requisitions'],
        'offers' => ['view-recruitment', 'approve-offers'],
        'requests' => ['manage-candidate-privacy'],
    ];

    public function __construct(private Companies $companies) {}

    public function module(): string
    {
        return 'recruitment';
    }

    public function appliesTo(User $user): bool
    {
        return $this->allowed($user) !== [];
    }

    public function count(User $user): int
    {
        $kinds = $this->kinds($user);

        if ($kinds === []) {
            return 0;
        }

        $query = DB::query();

        foreach ($kinds as $kind => $pending) {
            $query->selectSub($pending->selectRaw('count(*)'), $kind);
        }

        return array_sum(array_map(fn (mixed $total): int => is_numeric($total) ? (int) $total : 0, get_object_vars($query->first() ?? new stdClass)));
    }

    public function items(User $user, int $limit): array
    {
        $kinds = $this->kinds($user);
        $slug = $this->companies->current()->slug;
        $rows = [
            ...(isset($kinds['requisitions']) ? $this->requisitions($kinds['requisitions'], $slug, $limit) : []),
            ...(isset($kinds['offers']) ? $this->offers($kinds['offers'], $slug, $limit) : []),
            ...(isset($kinds['requests']) ? $this->requests($kinds['requests'], $slug, $limit) : []),
        ];
        // What falls due first, then whatever waits longest; by the hour, not only the day.
        usort($rows, fn (array $a, array $b): int => [$a[0]->dueOn === null, $a[0]->dueOn, $a[1]] <=> [$b[0]->dueOn === null, $b[0]->dueOn, $b[1]]);

        return array_map(fn (array $row): PendingItem => $row[0], array_slice($rows, 0, $limit));
    }

    /**
     * The pending of each kind the person may resolve.
     *
     * @return array{requisitions?: Builder<Requisition>, offers?: Builder<Offer>, requests?: Builder<DataRequest>}
     */
    private function kinds(User $user): array
    {
        $dueBy = CarbonImmutable::now(config()->string('app.display_timezone'))->addDays(EloquentRecruitmentStanding::DUE_SOON_DAYS)->toDateString();
        $allowed = $this->allowed($user);
        $kinds = [];

        if (in_array('requisitions', $allowed, true)) {
            $kinds['requisitions'] = Requisition::query()->where('status', RequisitionStatus::Pending);
        }

        if (in_array('offers', $allowed, true)) {
            $kinds['offers'] = Offer::query()->where('status', OfferStatus::PendingApproval);
        }

        if (in_array('requests', $allowed, true)) {
            $kinds['requests'] = DataRequest::owed()->where('due_on', '<=', $dueBy);
        }

        return $kinds;
    }

    /**
     * The kinds whose every permission the person holds.
     *
     * @return list<string>
     */
    private function allowed(User $user): array
    {
        return array_keys(array_filter(self::PERMISSIONS, fn (array $permissions): bool => array_all($permissions, fn (string $permission): bool => $user->can($permission))));
    }

    /**
     * @param  Builder<Requisition>  $pending
     * @return list<array{PendingItem, CarbonImmutable}>
     */
    private function requisitions(Builder $pending, string $slug, int $limit): array
    {
        return array_values($pending->orderBy('created_at')->orderBy('id')->limit($limit)->get(['id', 'job_title', 'area', 'created_at'])
            ->map(fn (Requisition $requisition): array => [new PendingItem(
                'recruitment', "Requisición: {$requisition->job_title}", $requisition->area, null, self::day($requisition->created_at), null,
                route('tenant.recruitment.requisitions.index', [$slug, 'tab' => 'pending'], false), 'Revisar',
            ), $requisition->created_at])->all());
    }

    /**
     * @param  Builder<Offer>  $pending
     * @return list<array{PendingItem, CarbonImmutable}>
     */
    private function offers(Builder $pending, string $slug, int $limit): array
    {
        $offers = $pending->orderBy('created_at')->orderBy('id')->limit($limit)->get(['id', 'application_id', 'created_at']);
        $applications = Application::query()->whereIn('id', $offers->pluck('application_id'))->get(['id', 'candidate_id', 'vacancy_id'])->keyBy('id');
        $names = Candidate::query()->whereIn('id', $applications->pluck('candidate_id'))->pluck('name', 'id');
        $jobs = Vacancy::query()->whereIn('id', $applications->pluck('vacancy_id'))->pluck('title', 'id');

        return array_values($offers->map(function (Offer $offer) use ($applications, $names, $jobs, $slug): array {
            $application = $applications->get($offer->application_id);
            $job = $jobs[$application->vacancy_id ?? ''] ?? null;

            // An offer belongs to an application and that to a vacancy (foreign keys): a missing title is a broken invariant.
            if (! is_string($job)) {
                throw new UnexpectedValueException('An offer always has the vacancy of its application.');
            }

            $name = $names[$application->candidate_id ?? ''] ?? null;

            return [new PendingItem(
                'recruitment', "Oferta: {$job}", is_string($name) ? $name : null, null, self::day($offer->created_at), null,
                route('tenant.recruitment.offers.index', [$slug, 'tab' => 'pending', 'offer' => $offer->id], false), 'Aprobar',
            ), $offer->created_at];
        })->all());
    }

    /**
     * @param  Builder<DataRequest>  $pending
     * @return list<array{PendingItem, CarbonImmutable}>
     */
    private function requests(Builder $pending, string $slug, int $limit): array
    {
        $requests = $pending->orderBy('due_on')->orderBy('received_at')->orderBy('id')->limit($limit)->get(['id', 'candidate_id', 'received_at', 'due_on']);
        $people = Candidate::query()->whereIn('id', $requests->pluck('candidate_id'))->get(['id', 'name', 'blocked_at'])->keyBy('id');

        return array_values($requests->map(function (DataRequest $request) use ($people, $slug): array {
            $person = $people->get($request->candidate_id);

            return [new PendingItem(
                'recruitment', 'Solicitud de datos personales', $person !== null && $person->blocked_at === null ? $person->name : 'Candidato bloqueado', null,
                self::day($request->received_at), $request->due_on->toDateString(), route('tenant.recruitment.privacy.index', $slug, false), 'Responder',
            ), $request->received_at];
        })->all());
    }

    /** The day of a moment in the company's zone. */
    private static function day(CarbonImmutable $at): string
    {
        return $at->setTimezone(config()->string('app.display_timezone'))->toDateString();
    }
}
