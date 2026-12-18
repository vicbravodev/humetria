<?php

declare(strict_types=1);

namespace Database\Factories\Attendance;

use App\Models\User;
use App\Modules\Attendance\Enums\ReportPdfStatus;
use App\Modules\Attendance\Models\ReportPdf;
use Database\Factories\Tenancy\TenantFactory;
use Database\Factories\Tenancy\WorkCenterFactory;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * A PDF of the report for the authority being prepared, of a center of the same company.
 *
 * @extends Factory<ReportPdf>
 */
final class ReportPdfFactory extends Factory
{
    protected $model = ReportPdf::class;

    /**
     * @return array<model-property<ReportPdf>, mixed>
     */
    public function definition(): array
    {
        return [
            'tenant_id' => TenantFactory::new(),
            'work_center_id' => fn (array $attributes) => WorkCenterFactory::new()->createOne(['tenant_id' => $attributes['tenant_id']])->id,
            'requested_by' => User::factory(),
            'from' => '2027-01-04',
            'to' => '2027-01-10',
            'status' => ReportPdfStatus::Preparing,
        ];
    }
}
