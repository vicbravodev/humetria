<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Onboarding\Contracts\OnboardingFileOf;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\Companies;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Str;

/**
 * The offers of the company by tab (board Ofertas): waiting for approval, sent, accepted, declined, all. A version replaced by
 * a newer one is not a row: it shows with its offer, under «Oferta seleccionada». Searched by candidate or vacancy, a page at
 * a time, the newest first. The candidates and vacancies of a page are read once. Whoever may not see them gets the counts only.
 *
 * @phpstan-type OfferRow array{id: string, applicationId: string, candidateId: string, candidate: string, vacancy: string, pay: string, version: int, startOn: string, status: string, note: string, hasLetter: bool, terms: array<string, mixed>}
 */
final readonly class OffersPage
{
    public const int PER_PAGE = 20;

    /** The tabs and the states each shows; the first is the default. */
    private const array TABS = [
        'pending' => [OfferStatus::PendingApproval],
        'sent' => [OfferStatus::Sent],
        'accepted' => [OfferStatus::Accepted],
        'declined' => [OfferStatus::Declined],
        'all' => [OfferStatus::Draft, OfferStatus::PendingApproval, OfferStatus::Approved, OfferStatus::Sent, OfferStatus::Accepted, OfferStatus::Declined, OfferStatus::Withdrawn],
    ];

    public function __construct(private OfferApproval $approval, private OnboardingFileOf $files, private Companies $companies) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, string $search, string $selected, bool $sees = true): array
    {
        $tab = array_key_exists($tab, self::TABS) ? $tab : 'all';
        $byStatus = Offer::query()->toBase()->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status')->all();
        $counts = [];

        foreach (self::TABS as $name => $statuses) {
            $counts[$name] = array_sum(array_map(fn (OfferStatus $status): int => is_numeric($byStatus[$status->value] ?? null) ? (int) $byStatus[$status->value] : 0, $statuses));
        }

        return [
            'tab' => $tab,
            'counts' => $counts,
            'filters' => ['q' => $search],
            'offers' => $this->rows($tab, $sees ? $search : '', $sees),
            'selected' => $sees ? $this->selected($selected) : null,
        ];
    }

    /**
     * @return LengthAwarePaginator<int, OfferRow>
     */
    private function rows(string $tab, string $search, bool $sees): LengthAwarePaginator
    {
        $query = Offer::query()->whereIn('status', self::TABS[$tab])->when(! $sees, fn (Builder $none) => $none->whereRaw('false'));

        if (trim($search) !== '') {
            $query->whereIn('application_id', Application::query()->select('id')->where(fn (Builder $match) => $match
                ->whereIn('candidate_id', Candidate::query()->select('id')->matching(['name'], $search))
                ->orWhereIn('vacancy_id', Vacancy::query()->select('id')->matching(['title'], $search))));
        }

        $page = $query->orderByDesc('updated_at')->orderBy('id')->paginate(self::PER_PAGE)->withQueryString();
        $people = $this->people(array_values($page->getCollection()->map(fn (Offer $offer): string => $offer->application_id)->all()));

        return $page->through(fn (Offer $offer): array => $this->row($offer, $people[$offer->application_id] ?? null));
    }

    /**
     * The candidate and the vacancy of each application of a page.
     *
     * @param  list<string>  $applicationIds
     * @return array<string, array{candidateId: string, candidate: string, vacancy: string, schedule: string|null}>
     */
    private function people(array $applicationIds): array
    {
        $applications = Application::query()->whereIn('id', $applicationIds)->get(['id', 'candidate_id', 'vacancy_id']);
        $names = Candidate::query()->whereIn('id', $applications->pluck('candidate_id'))->pluck('name', 'id');
        $vacancies = Vacancy::query()->whereIn('id', $applications->pluck('vacancy_id'))->get(['id', 'title', 'schedule'])->keyBy('id');
        $people = [];

        foreach ($applications as $application) {
            $vacancy = $vacancies->get($application->vacancy_id);
            $name = $names[$application->candidate_id] ?? '';
            $people[$application->id] = ['candidateId' => $application->candidate_id, 'candidate' => is_string($name) ? $name : '', 'vacancy' => $vacancy->title ?? '', 'schedule' => $vacancy?->schedule];
        }

        return $people;
    }

    /**
     * @param  array{candidateId: string, candidate: string, vacancy: string, schedule: string|null}|null  $person
     * @return OfferRow
     */
    private function row(Offer $offer, ?array $person): array
    {
        $zone = config()->string('app.display_timezone');

        return [
            'id' => $offer->id,
            'applicationId' => $offer->application_id,
            'candidateId' => $person['candidateId'] ?? '',
            'candidate' => $person['candidate'] ?? '',
            'vacancy' => $person['vacancy'] ?? '',
            'pay' => OfferWording::pay($offer),
            'version' => $offer->version,
            'startOn' => $offer->start_on->toDateString(),
            'status' => $offer->status->value,
            'note' => $this->note($offer),
            'hasLetter' => $offer->signed_letter_file_id !== null,
            'terms' => [
                'salary' => $offer->salary_cents / 100, 'salaryUnit' => $offer->salary_unit, 'startOn' => $offer->start_on->toDateString(),
                'contractType' => $offer->contract_type, 'probationDays' => $offer->probation_days, 'managementOrSpecialist' => $offer->management_or_specialist,
                'conditions' => $offer->conditions ?? '', 'expiresOn' => $offer->expires_at?->setTimezone($zone)->toDateString() ?? '',
                'sentOn' => $offer->sent_at?->setTimezone($zone)->toDateString(),
            ],
        ];
    }

    /** What the row says under its state: until when, or how it was answered. */
    private function note(Offer $offer): string
    {
        $day = OfferWording::short(...);

        return match ($offer->status) {
            OfferStatus::Sent => $offer->awaitsAnswer() ? 'Vence el '.$day($offer->expires_at ?? CarbonImmutable::now()) : 'Venció el '.$day($offer->expires_at ?? CarbonImmutable::now()),
            OfferStatus::Accepted, OfferStatus::Declined => ($offer->status === OfferStatus::Accepted ? 'Aceptó' : 'Declinó').($offer->answered_by === 'candidate' ? ' en su enlace' : ', registrado a mano').' el '.$day($offer->answered_at ?? CarbonImmutable::now()),
            OfferStatus::Approved => 'Lista para enviar',
            default => '',
        };
    }

    /**
     * The offer in focus with every version of its application, the newest first, and why it waits for approval.
     *
     * @return array<string, mixed>|null
     */
    private function selected(string $id): ?array
    {
        $offer = Str::isUuid($id) ? Offer::query()->find($id) : null;

        if ($offer === null) {
            return null;
        }

        $person = $this->people([$offer->application_id])[$offer->application_id] ?? null;
        $vacancy = Vacancy::query()->whereKey(Application::query()->whereKey($offer->application_id)->value('vacancy_id'))->first();
        $versions = Offer::query()->where('application_id', $offer->application_id)->orderByDesc('version')->get();
        $hired = $offer->status === OfferStatus::Accepted ? Application::query()->whereKey($offer->application_id)->where('disposition', Disposition::Hired)->value('employee_id') : null;
        $file = is_string($hired) && Gate::allows('view-onboarding') ? $this->files->employee($hired) : null;

        return [
            ...$this->row($offer, $person),
            // The accepted offer of a hire leads to what follows: their onboarding file, for whoever sees onboarding.
            'onboardingUrl' => $file === null ? null : route('tenant.onboarding.files.show', [$this->companies->current()->slug, $file]),
            'approvalReason' => $offer->status === OfferStatus::PendingApproval && $vacancy !== null ? $this->approval->reason($offer, $vacancy) : null,
            'versions' => array_values($versions->map(fn (Offer $version): array => [
                'id' => $version->id, 'version' => $version->version, 'status' => $version->status->value,
                'line' => implode(' · ', array_filter([OfferWording::pay($version), 'inicio '.OfferWording::short($version->start_on, isDate: true), $version->probation_days > 0 ? "prueba de {$version->probation_days} días" : null])),
            ])->all()),
        ];
    }
}
