<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CareersPagePhoto;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A team photo of the careers page, whose file is not on any disk.
 *
 * @extends Factory<CareersPagePhoto>
 */
final class CareersPagePhotoFactory extends Factory
{
    protected $model = CareersPagePhoto::class;

    /**
     * @return array<model-property<CareersPagePhoto>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'path' => 'team/'.Str::uuid()->toString().'/'.Str::uuid()->toString().'.webp',
            'caption' => 'El equipo en planta',
            'position' => 0,
        ];
    }
}
