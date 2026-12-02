<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CareersStatusCode;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * The code of a company's status page for candidates.
 *
 * @extends Factory<CareersStatusCode>
 */
final class CareersStatusCodeFactory extends Factory
{
    protected $model = CareersStatusCode::class;

    /**
     * @return array<model-property<CareersStatusCode>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'code' => fn () => Str::random(24),
        ];
    }
}
