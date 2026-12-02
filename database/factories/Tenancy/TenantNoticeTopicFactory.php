<?php

declare(strict_types=1);

namespace Database\Factories\Tenancy;

use App\Modules\Tenancy\Data\NoticeTopic;
use App\Modules\Tenancy\Models\Tenant;
use App\Modules\Tenancy\Models\TenantNoticeTopic;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<TenantNoticeTopic>
 */
final class TenantNoticeTopicFactory extends Factory
{
    protected $model = TenantNoticeTopic::class;

    /**
     * @return array<model-property<TenantNoticeTopic>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => Tenant::factory(),
            'topic' => NoticeTopic::Attendance,
            'whatsapp_enabled' => true,
            'person_can_mute' => true,
        ];
    }
}
