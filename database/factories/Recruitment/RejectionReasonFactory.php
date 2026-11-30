<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\RejectionReason;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A reason of the catalog, in use.
 *
 * @extends Factory<RejectionReason>
 */
final class RejectionReasonFactory extends Factory
{
    protected $model = RejectionReason::class;

    /**
     * @return array<model-property<RejectionReason>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => fake()->unique()->words(3, true),
            'position' => 0,
        ];
    }
}
