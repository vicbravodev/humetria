<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A notice of the portal on its way by WhatsApp: what its message reads when it runs (the queue carries only ids). A month later its
 * message ended long ago (the job gives up after three days), so it is pruned.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $employee_id
 * @property string $template
 * @property list<string> $parameters
 * @property string $route_name
 * @property string $subject_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'employee_id', 'template', 'parameters', 'route_name', 'subject_id'])]
final class SentNotice extends Model
{
    use BelongsToCurrentTenant, HasVersion4Uuids, MassPrunable;

    protected $table = 'worker_sent_notices';

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')->where('created_at', '<', CarbonImmutable::now()->subDays(30));
    }

    /** The notice in whichever company it belongs to: a failed message is announced before any company is chosen. */
    public static function findInAnyCompany(string $id): ?self
    {
        return self::query()->withoutGlobalScope('tenant')->find($id);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['parameters' => 'array'];
    }
}
