<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Onboarding\EmploymentContractFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The data of a file's art. 25 contract the person captures once hired: marital status, nationality and address (fr. I)
 * and their beneficiaries, all encrypted. Then what RH writes where the accepted offer says nothing (each null: what the
 * offer says), and the person's acknowledgement: the key that signed it, when, and the SHA-256 of the contract they read.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $onboarding_file_id
 * @property string|null $marital_status
 * @property string|null $nationality
 * @property string|null $address
 * @property list<array{name: string, relationship: string, percent: int}>|null $beneficiaries
 * @property bool|null $gender_confirmed
 * @property string|null $contract_type
 * @property CarbonImmutable|null $ends_on
 * @property int|null $probation_days
 * @property bool|null $management_or_specialist
 * @property string|null $services
 * @property string|null $schedule
 * @property int|null $salary_cents
 * @property string|null $salary_unit
 * @property string|null $pay_day
 * @property string|null $pay_place
 * @property string|null $acknowledged_credential_id
 * @property CarbonImmutable|null $acknowledged_at
 * @property string|null $acknowledged_sha256
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'onboarding_file_id', 'marital_status', 'nationality', 'address', 'beneficiaries', 'gender_confirmed', 'contract_type', 'ends_on', 'probation_days',
    'management_or_specialist', 'services', 'schedule', 'salary_cents', 'salary_unit', 'pay_day', 'pay_place', 'acknowledged_credential_id', 'acknowledged_at', 'acknowledged_sha256'])]
#[UseFactory(EmploymentContractFactory::class)]
final class EmploymentContract extends Model
{
    /** @use HasFactory<EmploymentContractFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'marital_status' => 'encrypted',
            'nationality' => 'encrypted',
            'address' => 'encrypted',
            'beneficiaries' => 'encrypted:array',
            'gender_confirmed' => 'boolean',
            'ends_on' => 'immutable_date',
            'probation_days' => 'integer',
            'management_or_specialist' => 'boolean',
            'salary_cents' => 'integer',
            'acknowledged_at' => 'immutable_datetime',
        ];
    }
}
