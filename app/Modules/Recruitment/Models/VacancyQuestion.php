<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\QuestionType;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\VacancyQuestionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A question the vacancy asks whoever applies; a knockout one rejects an answer other than the one it expects.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string $text
 * @property QuestionType $type
 * @property list<string>|null $options
 * @property bool $knockout
 * @property mixed $knockout_answer
 * @property int $position
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'text', 'type', 'options', 'knockout', 'knockout_answer', 'position'])]
#[UseFactory(VacancyQuestionFactory::class)]
final class VacancyQuestion extends Model
{
    /** @use HasFactory<VacancyQuestionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => QuestionType::class,
            'options' => 'array',
            'knockout' => 'boolean',
            'knockout_answer' => 'array',
            'position' => 'integer',
        ];
    }
}
