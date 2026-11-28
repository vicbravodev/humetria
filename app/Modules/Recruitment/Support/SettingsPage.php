<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use App\Modules\Recruitment\Enums\Catalog;
use App\Modules\Recruitment\Enums\EmailTemplate;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use Illuminate\Pagination\LengthAwarePaginator;

/**
 * What the company adjusts of Reclutamiento, by tab: the settings, the two catalogs (in use first, archived last), the texts
 * of its emails, the stages of its default pipeline and the content of its careers page (CareersSettingsPage). The tabs count what is in use, whichever is open.
 *
 * @phpstan-type EntryRow array{id: string, name: string, archived: bool, system: bool}
 */
final readonly class SettingsPage
{
    public const int PER_PAGE = 15;

    /** The tabs, the first is the default. */
    public const array TABS = ['general', 'catalogs', 'emails', 'process', 'careers'];

    /**
     * @return array<string, mixed>
     */
    public function show(string $tab, RecruitmentSetting $setting): array
    {
        $template = PipelineTemplate::query()->where('is_default', true)->sole();

        return [
            'tab' => in_array($tab, self::TABS, true) ? $tab : self::TABS[0],
            'counts' => ['reasons' => RejectionReason::query()->whereNull('archived_at')->count(), 'sources' => Source::query()->whereNull('archived_at')->count()],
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
