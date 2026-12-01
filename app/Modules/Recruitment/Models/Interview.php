<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\InterviewFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * An interview of an application in one stage: when, where or by which link. Its sequence goes up each time its
 * invitation changes; a cancelled one stays for the record and counts nowhere.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string $pipeline_stage_id
 * @property CarbonImmutable $starts_at
 * @property CarbonImmutable $ends_at
 * @property string|null $location
 * @property string|null $meeting_url
 * @property int $sequence
 * @property CarbonImmutable|null $cancelled_at
 * @property CarbonImmutable|null $reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'application_id', 'pipeline_stage_id', 'starts_at', 'ends_at', 'location', 'meeting_url', 'sequence', 'cancelled_at', 'reminded_at'])]
#[UseFactory(InterviewFactory::class)]
final class Interview extends Model
{
    /** @use HasFactory<InterviewFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'starts_at' => 'immutable_datetime',
            'ends_at' => 'immutable_datetime',
            'sequence' => 'integer',
            'cancelled_at' => 'immutable_datetime',
            'reminded_at' => 'immutable_datetime',
        ];
    }
}
