<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Models;

use App\Concerns\BelongsToCurrentTenant;
use App\Modules\Surveys\Enums\InvitationStatus;
use Carbon\CarbonImmutable;
use Database\Factories\Surveys\InvitationFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\Table;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Attributes\WithoutTimestamps;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * A person of the roster invited to an application: the hash of their one-time link and the coarse group they were
 * invited in. Only the hash is stored; the link exists only in the message, the same in every one of them. `answered` is
 * the only trace of having answered, with no hour: the row has no timestamps, so marking it leaves none behind.
 *
 * @property string $id
 * @property string $tenant_id
 * @property string $application_id
 * @property string $employee_id
 * @property string|null $token_hash
 * @property int $token_version
 * @property InvitationStatus|null $invitation_status
 * @property string|null $invitation_batch
 * @property string|null $invited_via
 * @property CarbonImmutable|null $invited_at
 * @property bool $answered
 * @property bool $cancelled
 * @property bool $cancelled_by_close
 * @property string|null $work_center_id
 * @property string|null $area_id
 * @property string|null $tenure_band
 */
#[Table('survey_invitations')]
#[Fillable(['tenant_id', 'application_id', 'employee_id', 'token_hash', 'token_version', 'invitation_status', 'invitation_batch', 'invited_via', 'invited_at', 'answered', 'cancelled', 'cancelled_by_close', 'work_center_id', 'area_id', 'tenure_band'])] // @pest-mutate-ignore: RemoveArrayItem
#[WithoutTimestamps]
#[UseFactory(InvitationFactory::class)]
final class Invitation extends Model
{
    /** @use HasFactory<InvitationFactory> */
    use BelongsToCurrentTenant, HasFactory, HasVersion4Uuids;

    public static function hashToken(string $token): string
    {
        return hash('sha256', $token);
    }

    /**
     * The person's link token: derived from the invitation's id with the application's secret key, so every message
     * carries the same link and nothing but its hash is ever stored.
     */
    public function surveyToken(): string
    {
        // A rotated link (the mail took over from WhatsApp) carries its version; version 0 has none.
        $version = $this->token_version > 0 ? ":{$this->token_version}" : '';

        return hash_hmac('sha256', "surveys-link:{$this->id}{$version}", config()->string('app.key'));
    }

    /** A new link for the person: the one that went out stops working, so nobody has two live links for one invitation. */
    public function rotateToken(): string
    {
        $this->token_version++;
        $token = $this->surveyToken();
        $this->update(['token_version' => $this->token_version, 'token_hash' => self::hashToken($token)]);

        return $token;
    }

    /**
     * Who the application invited: every invitation but those cancelled before it closed (the person left). The close cancels
     * who had not answered, and they still count.
     *
     * @param  Builder<self>  $query
     */
    public function scopeInvited(Builder $query): void
    {
        $query->where(fn (Builder $invited) => $invited->where('cancelled', false)->orWhere('cancelled_by_close', true));
    }

    /**
     * @return BelongsTo<Application, $this>
     */
    public function application(): BelongsTo
    {
        return $this->belongsTo(Application::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'token_version' => 'integer',
            'answered' => 'boolean',
            'cancelled' => 'boolean',
            'cancelled_by_close' => 'boolean',
            'invited_at' => 'immutable_datetime',
            'invitation_status' => InvitationStatus::class,
        ];
    }
}
