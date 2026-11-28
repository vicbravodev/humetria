<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\StageType;
use App\Modules\Recruitment\Enums\TransitionEvent;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\StageTransitionFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One step of an application: what happened (its event) between which stages, with its own vacancy and source, and a copy
 * of its application's id, day of application and whether it was internal: the metrics read it even after the
 * application is deleted. It only takes inserts (a trigger of Postgres refuses the rest, but the emptying of
 * application_id).
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $vacancy_id
 * @property string|null $application_id
 * @property string $application_ref
 * @property CarbonImmutable $applied_at
 * @property bool $internal
 * @property TransitionEvent $event
 * @property StageType|null $from_type
 * @property StageType $to_type
 * @property string|null $from_stage_id
 * @property string|null $to_stage_id
 * @property string $source_id
 * @property string|null $actor_key
 * @property CarbonImmutable $occurred_at
 * @property CarbonImmutable $created_at
 */
#[Fillable(['tenant_id', 'vacancy_id', 'application_id', 'application_ref', 'applied_at', 'internal', 'event', 'from_type', 'to_type', 'from_stage_id', 'to_stage_id', 'source_id', 'actor_key', 'occurred_at'])]
#[UseFactory(StageTransitionFactory::class)]
final class StageTransition extends Model
{
    /** @use HasFactory<StageTransitionFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public const null UPDATED_AT = null;

    /**
     * Every writer goes through here: a step copies, from its application, its id, the day it applied and whether it came
     * from inside the company, so the metrics still read them once the retention empties application_id.
     */
    protected static function booted(): void
    {
        self::creating(function (self $transition): void {
            $application = Application::query()->withoutGlobalScopes()->where('tenant_id', $transition->tenant_id)
                ->findOrFail($transition->application_id, ['id', 'applied_at', 'employee_id']);
            $transition->application_ref = $application->id;
            $transition->applied_at = $application->applied_at;
            // A writer that changes the person of the application in the same step (hiring) tells it itself.
            $transition->internal ??= $application->employee_id !== null;
        });
    }

    /** The candidate accepted or declined the offer of the application, in the stage it is in: by themselves, or as RH recorded it. */
    public static function answered(Application $application, bool $accepted, string $actorKey, CarbonImmutable $at): void
    {
        $type = PipelineStage::query()->whereKey($application->pipeline_stage_id)->valueOrFail('type');

        self::query()->create([
            'tenant_id' => $application->tenant_id, 'vacancy_id' => $application->vacancy_id, 'application_id' => $application->id,
            'event' => $accepted ? TransitionEvent::Accepted : TransitionEvent::Declined, 'from_type' => $type, 'to_type' => $type,
            'from_stage_id' => $application->pipeline_stage_id, 'to_stage_id' => $application->pipeline_stage_id, 'source_id' => $application->source_id,
            'actor_key' => $actorKey, 'occurred_at' => $at,
        ]);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'event' => TransitionEvent::class,
            'from_type' => StageType::class,
            'to_type' => StageType::class,
            'occurred_at' => 'immutable_datetime',
            'applied_at' => 'immutable_datetime',
            'internal' => 'boolean',
        ];
    }
}
