<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\VacancyAudience;
use App\Modules\Recruitment\Enums\VacancyOrigin;
use App\Modules\Recruitment\Enums\VacancyStatus;
use App\Modules\Recruitment\Models\Vacancy;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A draft vacancy started by RH, with a slug of its own.
 *
 * @extends Factory<Vacancy>
 */
final class VacancyFactory extends Factory
{
    protected $model = Vacancy::class;

    /**
     * @return array<model-property<Vacancy>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'title' => 'Operador de producción',
            'slug' => fn () => 'operador-de-produccion-'.Str::lower(Str::random(8)),
            'audience' => VacancyAudience::External,
            'status' => VacancyStatus::Draft,
            'origin' => VacancyOrigin::Hr,
            'ai_enabled' => false,
        ];
    }

    /** Published and taking applications. */
    public function open(): self
    {
        return $this->state(['status' => VacancyStatus::Open, 'published_at' => now()]);
    }
}
