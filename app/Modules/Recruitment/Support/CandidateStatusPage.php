<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Enums\Disposition;
use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Candidate;
use App\Modules\Recruitment\Models\CandidateConsent;
use App\Modules\Recruitment\Models\DataRequest;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Data\CompanySummary;
use Carbon\CarbonImmutable;

/**
 * What the candidate sees of their own process (board estado-candidato): each application with its stage in their words,
 * never the company's name for it nor why a process ended; the offer in force, when there is one; and their requests.
 */
final class CandidateStatusPage
{
    public function __construct(private readonly Retention $retention) {}

    /** By stage type: the badge and what it means for the person. */
    private const array STAGES = [
        'applied' => ['Recibida', 'Recibimos su postulación. La empresa la revisará pronto.'], // @pest-mutate-ignore: RemoveArrayItem
        'screening' => ['En revisión', 'La empresa está revisando su perfil.'], // @pest-mutate-ignore: RemoveArrayItem
        'interview' => ['Entrevista', 'La empresa quiere conocerle en una entrevista. Le escribirá para acordar el día y la hora.'], // @pest-mutate-ignore: RemoveArrayItem
        'assessment' => ['Evaluación', 'Está en la etapa de evaluación. La empresa le dirá qué sigue.'], // @pest-mutate-ignore: RemoveArrayItem
        'offer' => ['Oferta', 'Le hicimos una oferta. Revísela y díganos si la acepta.'], // @pest-mutate-ignore: RemoveArrayItem
        'hired' => ['Contratación', 'La empresa decidió contratarle. Le escribirá con los siguientes pasos.'], // @pest-mutate-ignore: RemoveArrayItem
    ];

    /**
     * @return array<string, mixed>
     */
    public function show(Candidate $candidate, CompanySummary $company): array
    {
        $applications = Application::query()->where('candidate_id', $candidate->id)->orderBy('applied_at')->orderBy('id')->get();
        $vacancies = Vacancy::query()->whereIn('id', $applications->pluck('vacancy_id'))->get(['id', 'title', 'schedule'])->keyBy('id');
        $stages = PipelineStage::query()->whereIn('id', $applications->pluck('pipeline_stage_id'))->get(['id', 'type'])->keyBy('id');
        // The offer the person has seen: the latest sent, whether they answered it or not (a withdrawn one is gone).
        $offers = Offer::query()->whereIn('application_id', $applications->pluck('id'))->whereIn('status', [OfferStatus::Sent, OfferStatus::Accepted, OfferStatus::Declined])
            ->orderBy('version')->get()->keyBy('application_id');
        // The latest request of each kind still owed to them: until its answer reaches them they see it is on its way.
        $requests = DataRequest::owed()->where('candidate_id', $candidate->id)->orderBy('received_at')->get()->keyBy(fn (DataRequest $request): string => $request->type->value);

        return [
            'company' => $company->tradeName,
            'applications' => $applications->map(function (Application $application) use ($company, $vacancies, $stages, $offers): array {
                $type = $stages->get($application->pipeline_stage_id)->type ?? StageType::Applied;
                $step = array_search($type, StageType::cases(), true) + 1;
                $active = $application->disposition === Disposition::Active;
                $offer = $offers[$application->id] ?? null;
                $steps = range(1, count(StageType::cases()));

                return [
                    'id' => $application->id,
                    'vacancy' => $vacancies->get($application->vacancy_id)->title ?? '',
                    'state' => $this->state($application->disposition),
                    'stage' => self::STAGES[$type->value][0],
                    'step' => $step,
                    'stages' => array_map(fn (int $index): string => match ($index <=> $step) {
                        -1 => 'done', 0 => 'current', 1 => 'pending'
                    }, $steps),
                    'message' => $this->message($application, $type),
                    'withdrawUrl' => $active ? route('careers.status.withdraw', [$company->slug, $application->id]) : null,
                    'offer' => $offer instanceof Offer && ($active || $offer->status === OfferStatus::Accepted) ? $this->offer($offer, $company, $active, $vacancies->get($application->vacancy_id)->schedule ?? null) : null,
                ];
            })->values()->all(),
            'dataRequests' => array_combine(
                array_map(fn (DataRequestType $type): string => $type->value, DataRequestType::cases()),
                array_map(fn (DataRequestType $type): ?array => ($request = $requests->get($type->value)) === null ? null : ['receivedOn' => self::day($request->received_at), 'dueOn' => self::date($request->due_on)], DataRequestType::cases()),
            ),
            'opposesAi' => $candidate->opposesAi(),
            'talentPool' => $this->talentPool($candidate, $company),
            'talentPoolLeftOn' => $this->leftTalentPool($candidate),
            // Whether they have a mobile, never which: the page keeps none of their contact.
            'whatsApp' => [
                'hasMobile' => $candidate->mobile !== null,
                'given' => CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::WhatsApp)->whereNull('revoked_at')->exists(),
                'url' => route('careers.status.whatsapp', $company->slug),
            ],
            'dataRequestDays' => config()->integer('recruitment.data_request_days'),
            'urls' => ['data' => route('careers.status.data', $company->slug), 'ai' => route('careers.status.ai', $company->slug)],
        ];
    }

    /**
     * Until when the company keeps their data in its talent pool (their latest valid consent), where they renew it, and
     * whether the data is erased when it ends: only when the pool is what keeps it (Retention), never for someone still in
     * a process or whose company's period runs longer. Null when they never joined it or revoked it.
     *
     * @return array{until: string, renewUrl: string, leaveUrl: string, erasesAtEnd: bool}|null
     */
    private function talentPool(Candidate $candidate, CompanySummary $company): ?array
    {
        $given = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::TalentPool)->whereNull('revoked_at')->max('given_at');
        $setting = RecruitmentSetting::query()->first();

        if (! is_string($given) || $setting === null) {
            return null;
        }

        return [
            'until' => self::day(CarbonImmutable::parse($given)->addMonthsNoOverflow($setting->talent_pool_months)),
            'renewUrl' => route('careers.status.pool', $company->slug),
            'leaveUrl' => route('careers.status.pool.leave', $company->slug),
            'erasesAtEnd' => $this->retention->poolKeepsData($setting, $candidate->id),
        ];
    }

    /** The day they left the talent pool, while they are out of it; null when they never joined it or are in it. */
    private function leftTalentPool(Candidate $candidate): ?string
    {
        $pool = CandidateConsent::query()->where('candidate_id', $candidate->id)->where('purpose', ConsentPurpose::TalentPool);
        $left = (clone $pool)->whereNull('revoked_at')->exists() ? null : $pool->max('revoked_at');

        return is_string($left) ? self::day(CarbonImmutable::parse($left)) : null;
    }

    private function state(Disposition $disposition): string
    {
        return match ($disposition) {
            Disposition::Active => 'active',
            Disposition::Withdrawn => 'withdrawn',
            Disposition::Rejected, Disposition::Closed => 'ended',
            Disposition::Hired => 'hired',
        };
    }

    private function message(Application $application, StageType $type): string
    {
        return match ($application->disposition) {
            Disposition::Active => self::STAGES[$type->value][1],
            Disposition::Hired => self::STAGES['hired'][1],
            Disposition::Rejected => 'El proceso terminó. Gracias por su interés.',
            Disposition::Closed => 'La vacante se cerró y el proceso terminó. Gracias por su interés.',
            Disposition::Withdrawn => 'Retiró su postulación el '.self::day($application->disposed_at ?? CarbonImmutable::now()).'.',
        };
    }

    /**
     * The offer sent, as the candidate reads it: its terms, until when it may be answered and where it stands. The buttons
     * only while they may still answer it.
     *
     * @return array{version: int, sentOn: string|null, expiresAt: string|null, state: string, answeredOn: string|null, terms: list<array{label: string, value: string}>, acceptUrl: string|null, declineUrl: string|null}
     */
    private function offer(Offer $offer, CompanySummary $company, bool $active, ?string $schedule): array
    {
        $open = $active && $offer->awaitsAnswer();

        return [
            'version' => $offer->version,
            'sentOn' => $offer->sent_at === null ? null : self::day($offer->sent_at),
            'expiresAt' => $offer->expires_at === null ? null : OfferWording::moment($offer->expires_at),
            'state' => match (true) { // @pest-mutate-ignore: TrueToFalse
                $offer->status === OfferStatus::Accepted => 'accepted',
                $offer->status === OfferStatus::Declined => 'declined',
                $open => 'open',
                default => 'expired',
            },
            'answeredOn' => $offer->answered_at === null ? null : self::day($offer->answered_at),
            'terms' => OfferWording::terms($offer, $schedule),
            'acceptUrl' => $open ? route('careers.status.offers.accept', [$company->slug, $offer->id]) : null,
            'declineUrl' => $open ? route('careers.status.offers.decline', [$company->slug, $offer->id]) : null,
        ];
    }

    /** A moment, on its day in Mexico. */
    private static function day(CarbonImmutable $moment): string
    {
        return self::date($moment->setTimezone(config()->string('app.display_timezone')));
    }

    /** A calendar date, as it is (a date column has no time zone to move it by). */
    private static function date(CarbonImmutable $date): string
    {
        return $date->translatedFormat('j \\d\\e F \\d\\e Y');
    }
}
