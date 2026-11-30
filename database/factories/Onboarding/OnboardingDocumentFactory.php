<?php

declare(strict_types=1);

namespace Database\Factories\Onboarding;

use App\Modules\Onboarding\Enums\DocumentStatus;
use App\Modules\Onboarding\Enums\RejectionReason;
use App\Modules\Onboarding\Models\OnboardingDocument;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * A required document of a file, not handed in yet.
 *
 * @extends Factory<OnboardingDocument>
 */
final class OnboardingDocumentFactory extends Factory
{
    protected $model = OnboardingDocument::class;

    /**
     * @return array<model-property<OnboardingDocument>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'onboarding_file_id' => fn (array $attributes) => OnboardingFileFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'name' => 'Comprobante de domicilio',
            'required' => true,
            'position' => 0,
            'status' => DocumentStatus::Pending,
        ];
    }

    /** Handed in by the person, waiting for RH. */
    public function uploaded(): self
    {
        return $this->state(fn (): array => ['status' => DocumentStatus::Uploaded, 'path' => 'onboarding/'.Str::uuid()->toString().'.pdf', 'mime' => 'application/pdf', 'bytes' => 2048, 'original_name' => 'recibo-luz.pdf', 'uploaded_at' => now()]);
    }

    public function accepted(): self
    {
        return $this->uploaded()->state(['status' => DocumentStatus::Accepted, 'reviewed_at' => now()]);
    }

    public function rejected(): self
    {
        return $this->uploaded()->state(['status' => DocumentStatus::Rejected, 'reviewed_at' => now(), 'rejection_reason' => RejectionReason::Illegible]);
    }
}
