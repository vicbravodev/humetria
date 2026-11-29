<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\VacancyInterviewerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * Someone who interviews for a vacancy: a member of the panel (user:{id}) or a manager of the portal (employee:{uuid}).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string $interviewer_key
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'interviewer_key'])]
#[UseFactory(VacancyInterviewerFactory::class)]
final class VacancyInterviewer extends Model
{
    /** @use HasFactory<VacancyInterviewerFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;
}
