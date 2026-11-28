<?php

declare(strict_types=1);

namespace Database\Factories\Onboarding;

use App\Modules\Onboarding\Models\DocumentRequirement;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A required document of a company's catalog.
 *
 * @extends Factory<DocumentRequirement>
 */
final class DocumentRequirementFactory extends Factory
{
    protected $model = DocumentRequirement::class;

    /**
     * @return array<model-property<DocumentRequirement>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'name' => fn () => 'Documento '.fake()->unique()->numerify('####'),
            'required' => true,
            'position' => 0,
        ];
    }
}
