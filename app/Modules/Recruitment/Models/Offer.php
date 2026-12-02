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
 * @property string|null $signed_letter_file_id
 * @property CarbonImmutable|null $expiry_reminded_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'application_id', 'version', 'status', 'salary_cents', 'salary_unit', 'start_on', 'contract_type', 'probation_days', 'management_or_specialist', 'conditions', 'expires_at', 'sent_at', 'answered_at', 'accepted_ip', 'accepted_user_agent', 'answered_by', 'approved_by_user_id', 'signed_letter_file_id', 'expiry_reminded_at'])]
#[UseFactory(OfferFactory::class)]
final class Offer extends Model
{
    /** @use HasFactory<OfferFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The states of the one offer an application has in play (a partial unique index keeps it one). */
    public const array IN_PLAY = [OfferStatus::Draft, OfferStatus::PendingApproval, OfferStatus::Approved, OfferStatus::Sent];

    /** The offer the candidate accepted, if any: what hiring (Task 21) starts from. */
    public static function acceptedFor(string $applicationId): ?self
    {
        return self::query()->where('application_id', $applicationId)->where('status', OfferStatus::Accepted)->first();
    }

    /** Sent and still in time: the candidate may answer it. */
    public function awaitsAnswer(): bool
    {
        return $this->status === OfferStatus::Sent && $this->expires_at?->isFuture() === true;
    }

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
            'expiry_reminded_at' => 'immutable_datetime',
            'approved_by_user_id' => 'integer',
        ];
    }
}
