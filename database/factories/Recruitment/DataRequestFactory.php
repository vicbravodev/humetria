<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\DataRequestType;
use App\Modules\Recruitment\Models\DataRequest;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * An open access request of a candidate of its company, received today and due in 20 days.
 *
 * @extends Factory<DataRequest>
 */
final class DataRequestFactory extends Factory
{
    protected $model = DataRequest::class;

    /**
     * @return array<model-property<DataRequest>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'type' => DataRequestType::Access,
            'received_at' => now(),
            'due_on' => now()->addDays(20)->toDateString(),
            'status' => 'open',
        ];
    }

    public function answered(): self
    {
        return $this->state(['status' => 'answered', 'answered_at' => now(), 'delivered_at' => now()]);
    }
}
