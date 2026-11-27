<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\OfferStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\OfferFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * One version of the offer of an application: the salary, the start, the contract and its probation, and the candidate's
 * answer.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property int $version
 * @property OfferStatus $status
 * @property int $salary_cents
 * @property string $salary_unit
 * @property CarbonImmutable $start_on
 * @property string $contract_type
 * @property int $probation_days
 * @property bool $management_or_specialist
 * @property string|null $conditions
 * @property CarbonImmutable|null $expires_at
 * @property CarbonImmutable|null $sent_at
 * @property CarbonImmutable|null $answered_at
 * @property string|null $accepted_ip
 * @property string|null $accepted_user_agent
 * @property string|null $answered_by
 * @property int|null $approved_by_user_id
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'application_id', 'version', 'status', 'salary_cents', 'salary_unit', 'start_on', 'contract_type', 'probation_days', 'management_or_specialist', 'conditions', 'expires_at', 'sent_at', 'answered_at', 'accepted_ip', 'accepted_user_agent', 'answered_by', 'approved_by_user_id'])]
#[UseFactory(OfferFactory::class)]
final class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'version' => 'integer',
            'status' => OfferStatus::class,
            'salary_cents' => 'integer',
            'start_on' => 'immutable_date',
            'probation_days' => 'integer',
            'management_or_specialist' => 'boolean',
            'expires_at' => 'immutable_datetime',
            'sent_at' => 'immutable_datetime',
            'answered_at' => 'immutable_datetime',
            'approved_by_user_id' => 'integer',
        ];
    }
}
