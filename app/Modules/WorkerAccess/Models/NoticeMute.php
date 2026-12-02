<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Tenancy\Data\NoticeTopic;
use Carbon\CarbonImmutable;
use Database\Factories\WorkerAccess\NoticeMuteFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * A notice topic one person turned off on WhatsApp.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property NoticeTopic $topic
 * @property CarbonImmutable $created_at
 */
#[Table('worker_notice_mutes')]
#[Fillable(['tenant_id', 'employee_id', 'topic'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(NoticeMuteFactory::class)]
final class NoticeMute extends Model
{
    /** @use HasFactory<NoticeMuteFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public const UPDATED_AT = null;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['topic' => NoticeTopic::class, 'created_at' => 'immutable_datetime'];
    }
}
