<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\SentCandidateNoticeFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\MassPrunable;
use Illuminate\Database\Eloquent\Model;

/**
 * A notice to a candidate on its way by WhatsApp: what its message reads when it runs (the queue carries only ids). A month later
 * its message ended long ago (the job gives up after three days), so it is pruned.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property string $template
 * @property list<string> $parameters
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'candidate_id', 'template', 'parameters'])]
#[UseFactory(SentCandidateNoticeFactory::class)]
final class SentCandidateNotice extends Model
{
    /** @use HasFactory<SentCandidateNoticeFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids, MassPrunable;

    protected $table = 'recruitment_sent_notices';

    /** @return Builder<self> */
    public function prunable(): Builder
    {
        return self::query()->withoutGlobalScope('tenant')->where('created_at', '<', CarbonImmutable::now()->subDays(30));
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return ['parameters' => 'array'];
    }
}
