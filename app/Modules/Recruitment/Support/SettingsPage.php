<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Organization\Contracts\Roster;
use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\HiringManager;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Requisition;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Models\Vacancy;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What the company adjusts of Reclutamiento, by tab: the settings, the two catalogs (in use first, archived last), the texts
 * of its emails, the stages of its default pipeline, the people marked as hiring managers (newest first, with their
 * vacancies still open and the requisitions they asked for) and the content of its careers page (CareersSettingsPage). The
 * tabs count what is in use, whichever is open.
 *
 * @phpstan-type EntryRow array{id: string, name: string, archived: bool, system: bool}
 * @phpstan-type ManagerRow array{employeeId: string, name: string, where: string, vacancies: int, requisitions: int, since: string, active: bool}
 */
final readonly class SettingsPage
{
    public const int PER_PAGE = 15;

    /** The tabs, the first is the default. */
    public const array TABS = ['general', 'catalogs', 'emails', 'process', 'hiring', 'careers'];

    public function __construct(private Roster $roster, private WorkCenters $workCenters) {}

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, RecruitmentSetting $setting): array
    {
        $template = PipelineTemplate::query()->where('is_default', true)->sole();

        return [
            'tab' => in_array($tab, self::TABS, true) ? $tab : self::TABS[0],
            'counts' => ['reasons' => RejectionReason::query()->whereNull('archived_at')->count(), 'sources' => Source::query()->whereNull('archived_at')->count(), 'hiringManagers' => HiringManager::query()->count()],
            'settings' => [
                'retentionMonths' => $setting->retention_months,
                'talentPoolMonths' => $setting->talent_pool_months,
                'blockDays' => $setting->block_days,
                'rejectionDelayHours' => $setting->rejection_delay_hours,
                'offersAlwaysNeedApproval' => $setting->offers_always_need_approval,
                'aiEnabled' => $setting->ai_enabled,
                'privacyNotice' => $setting->privacy_notice,
                'privacyNoticeVersion' => $setting->privacy_notice_version,
                'nonDiscriminationStatement' => $setting->non_discrimination_statement,
            ],
            'reasons' => $this->entries(Catalog::RejectionReasons, 'reasons'),
            'sources' => $this->entries(Catalog::Sources, 'sources'),
            'hiringManagers' => $this->managers(),
            'emails' => array_map(fn (EmailTemplate $type): array => [
                'type' => $type->value,
                'label' => $type->label(),
                'subject' => $setting->email_templates[$type->value]['subject'] ?? '',
                'body' => $setting->email_templates[$type->value]['body'] ?? '',
            ], EmailTemplate::cases()),
            'pipeline' => [
                'id' => $template->id,
                'name' => $template->name,
                'stages' => PipelineStage::query()->where('pipeline_template_id', $template->id)->orderBy('position')->get()
                    ->map(fn (PipelineStage $stage): array => ['name' => $stage->name, 'type' => $stage->type->value, 'notifyCandidate' => $stage->notify_candidate])->all(),
            ],
            'stageTypes' => array_map(fn (StageType $type): array => ['value' => $type->value, 'label' => self::stageLabel($type)], StageType::cases()),
        ];
    }

    /** @return LengthAwarePaginator<int, EntryRow> */
    private function entries(Catalog $catalog, string $pageName): LengthAwarePaginator
    {
        return $catalog->query()->orderByRaw('archived_at is not null')->orderBy('position')->paginate(self::PER_PAGE, pageName: $pageName)->withQueryString()
            ->through(fn (RejectionReason|Source $entry): array => ['id' => $entry->id, 'name' => $entry->name, 'archived' => $entry->archived_at !== null, 'system' => $entry instanceof Source && $entry->system_key !== null]);
    }

    /**
     * The people marked as hiring managers, the newest first: one read of the roster, the centers, their open vacancies and
     * their requisitions for the whole page.
     *
     * @return LengthAwarePaginator<int, ManagerRow>
     */
    private function managers(): LengthAwarePaginator
    {
        $page = HiringManager::query()->orderByDesc('enabled_at')->orderBy('id')->paginate(self::PER_PAGE, pageName: 'managers')->withQueryString();
        $ids = array_values(array_map(fn (HiringManager $manager): string => $manager->employee_id, $page->getCollection()->all()));
        $people = $this->roster->findMany($ids);
        $centers = [];

        foreach ($this->workCenters->all() as $center) {
            $centers[$center->id] = $center->name;
        }

        $vacancies = Vacancy::query()->whereIn('hiring_manager_employee_id', $ids)->where('status', '!=', VacancyStatus::Closed)->toBase()
            ->selectRaw('hiring_manager_employee_id as id, count(*) as total')->groupBy('hiring_manager_employee_id')->pluck('total', 'id')->all();
        $requisitions = Requisition::query()->whereIn('requested_by_employee_id', $ids)->toBase()
            ->selectRaw('requested_by_employee_id as id, count(*) as total')->groupBy('requested_by_employee_id')->pluck('total', 'id')->all();
        $zone = config()->string('app.display_timezone');
        $count = fn (array $totals, string $id): int => is_numeric($totals[$id] ?? null) ? (int) $totals[$id] : 0;

        return $page->through(function (HiringManager $manager) use ($people, $centers, $vacancies, $requisitions, $zone, $count): array {
            $person = $people[$manager->employee_id] ?? null;

            return [
                'employeeId' => $manager->employee_id,
                'name' => $person->name ?? '',
                'where' => implode(' · ', array_filter([$person?->areaName, $person === null ? null : ($centers[$person->workCenterId] ?? null)])),
                'vacancies' => $count($vacancies, $manager->employee_id),
                'requisitions' => $count($requisitions, $manager->employee_id),
                'since' => $manager->enabled_at->setTimezone($zone)->toDateString(),
                'active' => $person !== null && $person->active,
            ];
        });
    }

    private static function stageLabel(StageType $type): string
    {
        return match ($type) {
            StageType::Applied => 'Postulación',
            StageType::Screening => 'Filtro',
            StageType::Interview => 'Entrevista',
            StageType::Assessment => 'Evaluación',
            StageType::Offer => 'Oferta',
            StageType::Hired => 'Contratación',
        };
    }
}
