<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CareersLocationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A work center as the careers page shows it to candidates: its public address, how to get there and a photo. One per
 * center the company chooses to show; the center itself stays in Tenancy and is read through its contract.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property string $public_address
 * @property string|null $how_to_get_there
 * @property string|null $photo_path
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id', 'public_address', 'how_to_get_there', 'photo_path'])]
#[UseFactory(CareersLocationFactory::class)]
final class CareersLocation extends Model
{
    /** @use HasFactory<CareersLocationFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;
}
