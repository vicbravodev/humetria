<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\StageType;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\PipelineStageFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A stage of a template or, copied from it, of one vacancy: its name is the company's, its type is fixed.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string|null $pipeline_template_id
 * @property string|null $vacancy_id
 * @property string $name
 * @property StageType $type
 * @property int $position
 * @property bool $notify_candidate
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'pipeline_template_id', 'vacancy_id', 'name', 'type', 'position', 'notify_candidate'])]
#[UseFactory(PipelineStageFactory::class)]
final class PipelineStage extends Model
{
    /** @use HasFactory<PipelineStageFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => StageType::class,
            'position' => 'integer',
            'notify_candidate' => 'boolean',
        ];
    }
}
