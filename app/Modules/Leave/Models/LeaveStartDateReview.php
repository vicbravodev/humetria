<?php

declare(strict_types=1);

namespace App\Modules\Leave\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Leave\LeaveStartDateReviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A start date of a person that changed after their periods were granted with the earlier one (criterio C-21): while RH
 * has not confirmed it the periods keep their year; confirmed, each takes the year that date gives its anniversary.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property CarbonImmutable $start_on
 * @property CarbonImmutable $raised_at
 * @property CarbonImmutable|null $confirmed_at
 * @property int|null $confirmed_by
 */
#[Fillable(['tenant_id', 'employee_id', 'start_on', 'raised_at', 'confirmed_at', 'confirmed_by'])]
#[UseFactory(LeaveStartDateReviewFactory::class)]
final class LeaveStartDateReview extends Model
{
    /** @use HasFactory<LeaveStartDateReviewFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public $timestamps = false;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'start_on' => 'immutable_date',
            'raised_at' => 'immutable_datetime',
            'confirmed_at' => 'immutable_datetime',
            'confirmed_by' => 'integer',
        ];
    }
}
