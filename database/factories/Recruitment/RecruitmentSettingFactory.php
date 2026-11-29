<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\RecruitmentSetting;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The settings of a company with the defaults of the design: 6 months of retention, 2 years of talent pool, 30 days blocked.
 *
 * @extends Factory<RecruitmentSetting>
 */
final class RecruitmentSettingFactory extends Factory
{
    protected $model = RecruitmentSetting::class;

    /**
     * @return array<model-property<RecruitmentSetting>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'retention_months' => 6,
            'talent_pool_months' => 24,
            'block_days' => 30,
            'rejection_delay_hours' => 24,
            'offers_always_need_approval' => false,
            'ai_enabled' => false,
            'privacy_notice' => 'Aviso de privacidad de prueba.',
            'privacy_notice_version' => 1,
            'non_discrimination_statement' => null,
            'email_templates' => [],
        ];
    }
}
