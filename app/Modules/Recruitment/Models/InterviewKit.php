<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\InterviewKitFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * The kit of an interview stage of a vacancy: its questions, in a fixed order.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $pipeline_stage_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'pipeline_stage_id'])]
#[UseFactory(InterviewKitFactory::class)]
final class InterviewKit extends Model
{
    /** @use HasFactory<InterviewKitFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;
}
