<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Enums\ConsentPurpose;
use App\Modules\Recruitment\Models\CandidateConsent;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * The consent of a candidate of its company to the process, under the first notice.
 *
 * @extends Factory<CandidateConsent>
 */
final class CandidateConsentFactory extends Factory
{
    protected $model = CandidateConsent::class;

    /**
     * @return array<model-property<CandidateConsent>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'purpose' => ConsentPurpose::Process,
            'notice_version' => 1,
            'given_at' => now(),
        ];
    }
}
