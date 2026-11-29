<?php

declare(strict_types=1);

namespace Database\Factories\Recruitment;

use App\Modules\Recruitment\Models\CandidateFile;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Str;

/**
 * The CV of a candidate of its company, its text not read yet.
 *
 * @extends Factory<CandidateFile>
 */
final class CandidateFileFactory extends Factory
{
    protected $model = CandidateFile::class;

    /**
     * @return array<model-property<CandidateFile>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'candidate_id' => fn (array $attributes) => CandidateFactory::new()->state(['tenant_id' => $attributes['tenant_id']]),
            'kind' => 'cv',
            'path' => fn () => 'recruitment/'.Str::uuid()->toString().'.pdf',
            'mime' => 'application/pdf',
            'bytes' => 120_000,
            'original_name' => 'cv.pdf',
            'text_status' => 'pending',
        ];
    }
}
