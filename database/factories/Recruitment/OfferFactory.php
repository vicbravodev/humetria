<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\OfferStatus;
use App\Modules\Recruitment\Models\Offer;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A draft first version of the offer of an application of its company: indefinite contract, no probation.
 *
 * @extends Factory<Offer>
 */
final class OfferFactory extends Factory
{
    protected $model = Offer::class;

    /**
     * @return array<model-property<Offer>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'application_id' => fn (array $attributes) => ApplicationFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'version' => 1,
            'status' => OfferStatus::Draft,
            'salary_cents' => 1_400_000,
            'salary_unit' => 'MONTH',
            'start_on' => now()->addWeeks(2)->toDateString(),
            'contract_type' => 'indefinite',
            'probation_days' => 0,
            'management_or_specialist' => false,
        ];
    }

    /** Sent to the candidate, who has not answered. */
    public function sent(): self
    {
        return $this->state(['status' => OfferStatus::Sent, 'sent_at' => now(), 'expires_at' => now()->addDays(5)]);
    }

    public function accepted(): self
    {
        return $this->state(['status' => OfferStatus::Accepted, 'answered_at' => now(), 'answered_by' => 'candidate']);
    }
}
