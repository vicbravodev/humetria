<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\SystemSource;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\SourceFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Where an application came from, from the company's catalog: every application has one, and the metrics count by it. The
 * ones the platform records on its own carry a key (SystemSource): the company neither renames nor archives them.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $name
 * @property int $position
 * @property SystemSource|null $system_key
 * @property CarbonImmutable|null $archived_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'name', 'position', 'archived_at', 'system_key'])]
#[UseFactory(SourceFactory::class)]
final class Source extends Model
{
    /** @use HasFactory<SourceFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The source the platform records of that kind in the current company (seeded by EnsureRecruitmentDefaults). */
    public static function system(SystemSource $kind): self
    {
        return self::query()->where('system_key', $kind)->firstOrFail();
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'position' => 'integer',
            'archived_at' => 'immutable_datetime',
            'system_key' => SystemSource::class,
        ];
    }
}
