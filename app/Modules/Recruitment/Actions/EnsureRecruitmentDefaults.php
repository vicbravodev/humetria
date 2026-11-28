<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Actions;

use App\Modules\Recruitment\Models\PipelineStage;
use App\Modules\Recruitment\Models\PipelineTemplate;
use App\Modules\Recruitment\Models\RecruitmentSetting;
use App\Modules\Recruitment\Models\RejectionReason;
use App\Modules\Recruitment\Models\Source;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use App\Modules\Tenancy\Contracts\Companies;
use App\Modules\Tenancy\Contracts\CompanyRegistry;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;

/**
 * What a company needs to recruit, written the first time it opens any screen of the module: its settings, its catalogs
 * and its «Estándar» pipeline (RecruitmentDefaults). The catalogs and the pipeline go in only with the settings row, so a
 * default the company renamed or archived never comes back; an email type added later gets its default text.
 */
final readonly class EnsureRecruitmentDefaults
{
    public function __construct(private Companies $companies, private CompanyRegistry $registry) {}

    public function handle(): RecruitmentSetting
    {
        $setting = RecruitmentSetting::query()->first() ?? DB::transaction(fn (): RecruitmentSetting => $this->seed());
        $missing = array_diff_key(RecruitmentDefaults::emailTemplates(), $setting->email_templates);

        if ($missing !== []) {
            $setting->update(['email_templates' => [...$setting->email_templates, ...$missing]]);
        }

        return $setting;
    }

    private function seed(): RecruitmentSetting
    {
        $company = $this->companies->current();
        // Two first visits at once: the unique tenant_id keeps one row, and only the one that wrote it seeds the rest.
        $setting = RecruitmentSetting::query()->createOrFirst(['tenant_id' => $company->id], [
            ...RecruitmentDefaults::SETTINGS,
            'privacy_notice' => RecruitmentDefaults::privacyNotice($this->registry->find($company->id)->legalName ?? $company->tradeName, $company->tradeName, $this->companies->contact()),
            'privacy_notice_version' => 1,
            'non_discrimination_statement' => RecruitmentDefaults::NON_DISCRIMINATION,
            'email_templates' => RecruitmentDefaults::emailTemplates(),
        ]);

        if (! $setting->wasRecentlyCreated) {
            return $setting;
        }

        $now = now();
        RejectionReason::query()->insert($this->catalog($company->id, RecruitmentDefaults::REJECTION_REASONS));
        Source::query()->insert(array_map(fn (array $row): array => [...$row, 'system_key' => (RecruitmentDefaults::SYSTEM_SOURCES[$row['name']] ?? null)?->value], $this->catalog($company->id, RecruitmentDefaults::SOURCES)));

        $template = PipelineTemplate::query()->create(['tenant_id' => $company->id, 'name' => RecruitmentDefaults::PIPELINE, 'is_default' => true]);
        PipelineStage::query()->insert(array_map(fn (array $stage, int $position): array => [
            'id' => (string) Str::uuid(), 'tenant_id' => $company->id, 'pipeline_template_id' => $template->id, 'name' => $stage[0], 'type' => $stage[1]->value,
            'position' => $position, 'notify_candidate' => false, 'created_at' => $now, 'updated_at' => $now,
        ], RecruitmentDefaults::STAGES, array_keys(RecruitmentDefaults::STAGES)));

        Log::info('recruitment.defaults_seeded');

        return $setting;
    }

    /**
     * @param  list<string>  $names
     * @return list<array{id: string, tenant_id: string, name: string, position: int, created_at: \Carbon\CarbonImmutable, updated_at: \Carbon\CarbonImmutable}>
     */
    private function catalog(string $tenantId, array $names): array
    {
        $now = now();
        $rows = [];

        foreach ($names as $position => $name) {
            $rows[] = ['id' => (string) Str::uuid(), 'tenant_id' => $tenantId, 'name' => $name, 'position' => $position, 'created_at' => $now, 'updated_at' => $now];
        }

        return $rows;
    }
}
