<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CareersPagePhotoFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A photo of the team or of a place on the careers page, with its caption (which is also its alternative text). Six at most
 * per company, in the order they were added.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $path
 * @property string $caption
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'path', 'caption', 'position'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(CareersPagePhotoFactory::class)]
final class CareersPagePhoto extends Model
{
    /** @use HasFactory<CareersPagePhotoFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** @return array<string, string> */
    protected function casts(): array
    {
        return ['position' => 'integer'];
    }
}
