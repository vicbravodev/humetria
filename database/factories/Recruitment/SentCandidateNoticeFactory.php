<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\SentCandidateNotice;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A notice of an application's news to a candidate of its company, on its way by WhatsApp.
 *
 * @extends Factory<SentCandidateNotice>
 */
final class SentCandidateNoticeFactory extends Factory
{
    protected $model = SentCandidateNotice::class;

    /**
     * @return array<model-property<SentCandidateNotice>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'template' => 'application_update_v1',
            'parameters' => ['Técnico electricista', 'Acme'],
        ];
    }
}
