<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * «Privacidad» (board Privacidad, base: the complaints inbox): the ARCO requests of the candidates by tab, the ones still owed
 * (R28: open, or answered without the answer reaching the person) the first due on top, the fulfilled ones the latest first, searched by name or email a page at a time; and the blocked, only
 * as how many are erased on each day. A request of someone blocked shows no name nor email: nobody sees them anymore.
 *
 * @phpstan-type RequestRow array{id: string, candidateId: string, who: string, email: string|null, kind: string, type: string, receivedOn: string, dueOn: string, answeredOn: string|null, delivered: bool, deliveryFailed: bool, noEmail: bool, exportUrl: string, answerUrl: string, resendUrl: string|null, deliverUrl: string|null, details: string|null, person: array{name: string, mobile: string|null}|null, rectifyUrl: string|null, cancelUrl: string|null, works: bool}
 */
final readonly class PrivacyPage
{
    public const int PER_PAGE = 20; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    private const array TABS = ['open', 'answered', 'blocked']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(private Companies $companies) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, string $search): array
    {
        $tab = in_array($tab, self::TABS, true) ? $tab : 'open';
        $zone = config()->string('app.display_timezone');

        return [
            'tab' => $tab,
            'counts' => [
                'open' => DataRequest::owed()->count(),
                'answered' => DataRequest::query()->whereNotNull('delivered_at')->count(),
                'blocked' => Candidate::query()->whereNotNull('blocked_at')->count(),
            ],
            'filters' => ['q' => $search],
            'requests' => $this->requests($tab, $search),
            'blocked' => $tab === 'blocked' ? $this->erasures() : [],
            'today' => CarbonImmutable::now($zone)->toDateString(),
            'dataRequestDays' => config()->integer('recruitment.data_request_days'),
            // How long a cancelled candidate stays blocked before the retention erases them.
            'blockDays' => RecruitmentSetting::query()->value('block_days'),
        ];
    }

    /**
     * @return LengthAwarePaginator<int, RequestRow>
     */
    private function requests(string $tab, string $search): LengthAwarePaginator
    {
        $query = DataRequest::query()->when($tab === 'blocked', fn (Builder $none) => $none->whereRaw('false'))
            ->when($tab === 'answered', fn (Builder $fulfilled) => $fulfilled->whereNotNull('delivered_at'), fn (Builder $owed) => $owed->whereIn('id', DataRequest::owed()->select('id')));

        if (trim($search) !== '') {
            $query->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('blocked_at')->matching(['name', 'email'], $search));
        }

        $page = ($tab === 'answered' ? $query->orderByDesc('answered_at') : $query->orderBy('due_on')->orderBy('received_at'))->orderBy('id')
            ->paginate(self::PER_PAGE)->withQueryString();
        $people = Candidate::query()->whereIn('id', $page->getCollection()->pluck('candidate_id'))->get(['id', 'name', 'email', 'mobile', 'blocked_at'])->keyBy('id');
        // Whoever the company hired and still works there keeps their data (C-07): their erasure is answered, not done.
        $working = Application::query()->whereIn('candidate_id', $people->keys())->where('disposition', Disposition::Hired)
            ->whereIn('candidate_id', Candidate::query()->select('id')->whereNull('employment_ended_at'))->pluck('candidate_id')->flip();
        $slug = $this->companies->current()->slug;

        return $page->through(function (DataRequest $request) use ($people, $working, $slug): array {
            $person = $people->get($request->candidate_id);
            $visible = $person !== null && $person->blocked_at === null;
            $open = $visible && $request->status === 'open';
            $works = $working->has($request->candidate_id);
            $erasable = $open && ! $works && in_array($request->type, [DataRequestType::Cancellation, DataRequestType::Opposition], true);
            $rectifiable = $open && $request->type === DataRequestType::Rectification;

            return [
                'id' => $request->id,
                'candidateId' => $request->candidate_id,
                'who' => $visible ? $person->name : 'Candidato bloqueado',
                'email' => $visible ? $person->email : null,
                'kind' => CandidateArchive::REQUEST_TYPES[$request->type->value],
                'type' => $request->type->value,
                'receivedOn' => self::short($request->received_at),
                'dueOn' => $request->due_on->toDateString(),
                'answeredOn' => $request->answered_at === null ? null : self::short($request->answered_at),
                'delivered' => $request->delivered_at !== null,
                'deliveryFailed' => $request->delivery_failed_at !== null,
                'noEmail' => $person !== null && $person->email === null,
                'exportUrl' => route('tenant.recruitment.privacy.export', [$slug, $request->candidate_id]),
                'answerUrl' => route('tenant.recruitment.privacy.answer', [$slug, $request->id]),
                'resendUrl' => $request->status === 'answered' ? route('tenant.recruitment.privacy.resend', [$slug, $request->id]) : null,
                'deliverUrl' => $request->status === 'answered' && $request->delivered_at === null ? route('tenant.recruitment.privacy.deliver', [$slug, $request->id]) : null,
                // What they asked in their words: only while somebody may still see them.
                'details' => $visible ? $request->details : null,
                'person' => $rectifiable ? ['name' => $person->name, 'mobile' => $person->mobile] : null,
                'rectifyUrl' => $rectifiable ? route('tenant.recruitment.privacy.rectify', [$slug, $request->id]) : null,
                'cancelUrl' => $erasable ? route('tenant.recruitment.privacy.cancel', [$slug, $request->id]) : null,
                'works' => $works,
            ];
        });
    }

    /**
     * How many blocked candidates are erased on each day in Mexico: at most `block_days` days, the soonest first.
     *
     * @return list<array{deletesOn: string, count: int}>
     */
    private function erasures(): array
    {
        $days = RecruitmentSetting::query()->value('block_days');
        $rows = Candidate::query()->whereNotNull('blocked_at')->toBase()
            ->selectRaw('((blocked_at + make_interval(days => ?)) AT TIME ZONE ?)::date AS day, count(*) AS total', [is_int($days) ? $days : 0, config()->string('app.display_timezone')])
            ->groupBy('day')->orderBy('day')->get();

        return array_values($rows->map(fn (object $row): array => [
            'deletesOn' => self::short(CarbonImmutable::parse(property_exists($row, 'day') && is_string($row->day) ? $row->day : 'now', config()->string('app.display_timezone')), true),
            'count' => property_exists($row, 'total') && is_numeric($row->total) ? (int) $row->total : 0,
        ])->all());
    }

    /** «12 nov», on its day in Mexico; a calendar day as it is. */
    private static function short(CarbonImmutable $at, bool $isDate = false): string
    {
        return OfferWording::short($at, $isDate);
    }
}
