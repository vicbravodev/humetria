<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\InterviewInterviewerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone who takes part in an interview, by the same key as the interviewers of the vacancy.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $interview_id
 * @property string $interviewer_key
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'interview_id', 'interviewer_key'])]
#[UseFactory(InterviewInterviewerFactory::class)]
final class InterviewInterviewer extends Model
{
    /** @use HasFactory<InterviewInterviewerFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;
}
