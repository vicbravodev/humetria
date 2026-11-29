<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CareersLocation;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A work center of the same company as the careers page shows it, without a photo.
 *
 * @extends Factory<CareersLocation>
 */
final class CareersLocationFactory extends Factory
{
    protected $model = CareersLocation::class;

    /**
     * @return array<model-property<CareersLocation>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'public_address' => 'Av. Industria 100, Apodaca, N.L.',
        ];
    }
}
