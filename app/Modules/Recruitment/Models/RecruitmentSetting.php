<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\RecruitmentSettingFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * How a company runs its recruitment: the retention of candidates, the talent pool, the privacy notice and its version,
 * the texts of its emails and whether the AI helps. One per company; its defaults are written when the company starts
 * recruiting.
 *
 * @property string $id
 * @property string $tenant_id
 * @property int $retention_months
 * @property int $talent_pool_months
 * @property int $block_days
 * @property int $rejection_delay_hours
 * @property bool $offers_always_need_approval
 * @property bool $ai_enabled
 * @property string|null $privacy_notice
 * @property int $privacy_notice_version
 * @property string|null $non_discrimination_statement
 * @property array<string, array{subject: string, body: string}> $email_templates
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'retention_months', 'talent_pool_months', 'block_days', 'rejection_delay_hours', 'offers_always_need_approval', 'ai_enabled', 'privacy_notice', 'privacy_notice_version', 'non_discrimination_statement', 'email_templates'])]
#[UseFactory(RecruitmentSettingFactory::class)]
final class RecruitmentSetting extends Model
{
    /** @use HasFactory<RecruitmentSettingFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'retention_months' => 'integer',
            'talent_pool_months' => 'integer',
            'block_days' => 'integer',
            'rejection_delay_hours' => 'integer',
            'offers_always_need_approval' => 'boolean',
            'ai_enabled' => 'boolean',
            'privacy_notice_version' => 'integer',
            'email_templates' => 'array',
        ];
    }
}
