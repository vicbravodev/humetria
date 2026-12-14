<?php

declare(strict_types=1);

namespace App\Modules\Organization\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Organization\Enums\SignupLinkStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Organization\SignupLinkFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

/**
 * The address (and its QR) a work center shares so its people ask to be registered themselves. One at a time per center is
 * live (open or paused); a closed one is over for good. The link is found by the hash of its token; the token is kept
 * encrypted only to draw the QR and the poster again. The keyword, when RH sets one, is asked on the form.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $work_center_id
 * @property string|null $area_id
 * @property SignupLinkStatus $status
 * @property CarbonImmutable $expires_at
 * @property string|null $keyword encrypted
 * @property string $token_hash
 * @property string $token_encrypted encrypted
 * @property int|null $created_by_user_id
 * @property CarbonImmutable|null $closed_at
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['tenant_id', 'work_center_id', 'area_id', 'status', 'expires_at', 'keyword', 'token_hash', 'token_encrypted', 'created_by_user_id', 'closed_at'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(SignupLinkFactory::class)]
final class SignupLink extends Model
{
    /** @use HasFactory<SignupLinkFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    /** The token in the address, for the QR and the poster. */
    public function token(): string
    {
        return $this->token_encrypted;
    }

    /** The whole address people open, as RH copies it and the QR holds it. */
    public function address(): string
    {
        return route('signup.show', $this->token());
    }

    /** Past its date it takes no one, paused or not, until RH renews it. */
    public function expired(): bool
    {
        return $this->expires_at->lessThanOrEqualTo(now());
    }

    /** @return BelongsTo<Area, $this> */
    public function area(): BelongsTo
    {
        return $this->belongsTo(Area::class);
    }

    /** @return HasMany<SignupRequest, $this> */
    public function requests(): HasMany
    {
        return $this->hasMany(SignupRequest::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'status' => SignupLinkStatus::class,
            'expires_at' => 'immutable_datetime',
            'closed_at' => 'immutable_datetime',
            'keyword' => 'encrypted',
            'token_encrypted' => 'encrypted',
        ];
    }
}
