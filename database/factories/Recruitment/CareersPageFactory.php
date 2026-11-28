<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CareersPage;
use App\Modules\Recruitment\Support\RecruitmentDefaults;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The careers page of a company with nothing written yet: only the default steps.
 *
 * @extends Factory<CareersPage>
 */
final class CareersPageFactory extends Factory
{
    protected $model = CareersPage::class;

    /**
     * @return array<model-property<CareersPage>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'facts' => [],
            'values' => [],
            'benefits' => [],
            'steps' => RecruitmentDefaults::CAREERS_STEPS,
            'testimonials' => [],
        ];
    }
}
