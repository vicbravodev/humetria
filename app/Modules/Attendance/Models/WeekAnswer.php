<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Attendance\Enums\WeekAnswerEvent;
use Carbon\CarbonImmutable;
use Database\Factories\Attendance\WeekAnswerFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One thing that happened to a person's answer about a week (criterio 5.4): they confirmed it, disputed it with a reason,
 * RH resolved the dispute with a note, or the week went back to pending. Insert-only: the row of the week in
 * WeeklyConfirmation is only its current state and is cleared when the week reopens; this keeps every answer, with who
 * signed it and the version of the week read. In order by `seq`. Read by whoever may read the week, never from a log.
 *
 * @property string $id
 * @property int $seq
 * @property string $tenant_id
 * @property string $employee_id
 * @property CarbonImmutable $week_start
 * @property WeekAnswerEvent $event
 * @property string|null $credential_id
 * @property string|null $badge_id
 * @property string|null $signature_id
 * @property string|null $digest
 * @property string|null $reason
 * @property string|null $note
 * @property int|null $resolved_by
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'employee_id', 'week_start', 'event', 'credential_id', 'badge_id', 'signature_id', 'digest', 'reason', 'note', 'resolved_by'])] // @pest-mutate-ignore: RemoveArrayItem
#[Table('attendance_week_answers')]
#[UseFactory(WeekAnswerFactory::class)]
final class WeekAnswer extends Model
{
    /** @use HasFactory<WeekAnswerFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public const null UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['week_start' => 'immutable_date', 'event' => WeekAnswerEvent::class];
    }
}
