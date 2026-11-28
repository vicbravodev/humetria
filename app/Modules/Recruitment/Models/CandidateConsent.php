<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Recruitment\Enums\ConsentPurpose;
use Carbon\CarbonImmutable;
use Database\Factories\Recruitment\CandidateConsentFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;

/**
 * What a candidate consented to, under which version of the privacy notice, and when they revoked it.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $candidate_id
 * @property ConsentPurpose $purpose
 * @property int $notice_version
 * @property CarbonImmutable $given_at
 * @property CarbonImmutable|null $revoked_at
 * @property CarbonImmutable|null $renewal_reminded_at when it was asked to renew, 30 days before it ends (a talent pool's)
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'candidate_id', 'purpose', 'notice_version', 'given_at', 'revoked_at', 'renewal_reminded_at'])]
#[UseFactory(CandidateConsentFactory::class)]
final class CandidateConsent extends Model
{
    /** @use HasFactory<CandidateConsentFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'purpose' => ConsentPurpose::class,
            'notice_version' => 'integer',
            'given_at' => 'immutable_datetime',
            'revoked_at' => 'immutable_datetime',
            'renewal_reminded_at' => 'immutable_datetime',
        ];
    }
}
