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
 * and their beneficiaries, all encrypted.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $onboarding_file_id
 * @property string|null $marital_status
 * @property string|null $nationality
 * @property string|null $address
 * @property list<array{name: string, relationship: string, percent: int}>|null $beneficiaries
 * @property bool|null $gender_confirmed
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'onboarding_file_id', 'marital_status', 'nationality', 'address', 'beneficiaries', 'gender_confirmed'])]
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
        ];
    }
}
