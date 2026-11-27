<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\KitQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A question of an interview kit, tied to a requirement of the profile, with the four anchors of its scale.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $interview_kit_id
 * @property string $job_criterion_id
 * @property string $text
 * @property list<string> $anchors
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'interview_kit_id', 'job_criterion_id', 'text', 'anchors', 'position'])]
#[UseFactory(KitQuestionFactory::class)]
final class KitQuestion extends Model
{
    /** @use HasFactory<KitQuestionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'anchors' => 'array',
            'position' => 'integer',
        ];
    }
}
