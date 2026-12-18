<?php

declare(strict_types=1);

namespace App\Modules\Tenancy\Models;

use App\Concerns\SearchesText;
use App\Models\User;
use App\Modules\Tenancy\Enums\TenantRestriction;
use App\Modules\Tenancy\Enums\TenantRole;
use App\Modules\Tenancy\Enums\TenantStatus;
use App\Modules\Tenancy\Enums\TenantType;
use App\Modules\Tenancy\Enums\TenantView;
use Carbon\CarbonImmutable;
use Closure;
use Database\Factories\Tenancy\TenantFactory;
use Illuminate\Database\Eloquent\Attributes\Fillable;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder as EloquentBuilder;
use Illuminate\Database\Eloquent\Concerns\HasVersion4Uuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Query\Builder;

/**
 * A company that uses the platform. Its status follows its trial and paid dates, unless a person restricted it.
 *
 * @property string $id
 * @property string $legal_name
 * @property string $trade_name
 * @property string $rfc
 * @property string $slug
 * @property TenantType $type
 * @property CarbonImmutable|null $trial_started_at
 * @property CarbonImmutable|null $active_until
 * @property TenantRestriction|null $restriction
 * @property string|null $restriction_reason
 * @property CarbonImmutable|null $restricted_at
 * @property string|null $logo_path
 * @property bool $has_module_rows Whether tenant_modules has any row of it; without any, it has every module that exists.
 * @property bool $is_demo The one company prospects are shown; set only by whoever builds it, never from a request.
 * @property string $timezone The IANA zone of what is the company's and not a center's (billing, the owner's digests).
 * @property int|null $logo_width
 * @property int|null $logo_height
 * @property string|null $logo_dark_path The version of its logo for dark mode; only with a logo for light.
 * @property int|null $logo_dark_width
 * @property int|null $logo_dark_height
 * @property string|null $brand_color The accent of its own pages, as #rrggbb; null follows Humetría's.
 * @property string|null $app_icon_path The folder of its app's icon (SetTenantAppIcon); null keeps Humetría's.
 * @property string|null $app_icon_background The background behind the icon's mark, as #rrggbb; null is white.
 * @property string|null $app_short_name The name under the icon, up to 12 characters; null cuts the trade name.
 * @property string|null $mail_sender_name The name its emails go out in; null is its trade name.
 * @property string|null $reply_to Where its people's replies should go; used only once confirmed.
 * @property CarbonImmutable|null $reply_to_confirmed_at When someone opened the link sent to `reply_to`.
 * @property int|null $min_group The company's minimum of people per group (C-23); null follows the platform's.
 * @property string|null $employer_registration Its registration with the IMSS, the one its centers use unless they have their own.
 * @property int|null $owner_user_id Who at Humetría answers for the company (its account manager); never one of its members.
 * @property CarbonImmutable|null $last_access_at Only on the console's list: the latest sign-in of anyone who belongs to it.
 * @property int|null $seats_used Only on the console's list: the seats it uses; null without a plan.
 * @property int|null $seats_amount Only on the console's list: the seats its plan covers; null without a plan.
 * @property string|null $account_manager_name Only on the console's list: the name of who answers for it.
 * @property CarbonImmutable $created_at
 * @property CarbonImmutable $updated_at
 */
#[Fillable(['legal_name', 'trade_name', 'rfc', 'slug', 'type', 'trial_started_at', 'active_until', 'restriction', 'restriction_reason', 'restricted_at', 'logo_path', 'logo_width', 'logo_height', 'logo_dark_path', 'logo_dark_width', 'logo_dark_height', 'brand_color', 'app_icon_path', 'app_icon_background', 'app_short_name', 'mail_sender_name', 'reply_to', 'reply_to_confirmed_at', 'min_group', 'employer_registration'])] // @pest-mutate-ignore: RemoveArrayItem
#[UseFactory(TenantFactory::class)]
final class Tenant extends Model
{
    /** @use HasFactory<TenantFactory> */
    use HasFactory, HasVersion4Uuids, SearchesText;

    public const int TRIAL_DAYS = 14; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    /** Days without anyone of the company signing in before the console asks why. */
    public const int DORMANT_DAYS = 30;

    public function isUnion(): bool
    {
        return $this->type === TenantType::Union;
    }

    public function status(): TenantStatus
    {
        if ($this->restriction !== null) {
            return $this->restriction->status();
        }

        if ($this->active_until !== null) {
            return now()->lessThan($this->active_until) ? TenantStatus::Active : TenantStatus::Expired;
        }

        $trialEndsAt = $this->trialEndsAt();

        if ($trialEndsAt === null) {
            return TenantStatus::NotStarted;
        }

        return now()->lessThan($trialEndsAt) ? TenantStatus::Trial : TenantStatus::TrialEnded;
    }

    /**
     * The companies in a view of the console, by the same dates status() reads.
     *
     * @param  EloquentBuilder<self>  $query
     */
    public function scopeInView(EloquentBuilder $query, TenantView $view): void
    {
        $trialCutoff = now()->subDays(self::TRIAL_DAYS);

        match ($view) {
            TenantView::All => $query->where(fn (EloquentBuilder $shown) => $shown->whereNull('restriction')->orWhere('restriction', '<>', TenantRestriction::Archived)),
            TenantView::ReadOnly => $query->where('restriction', TenantRestriction::ReadOnly),
            TenantView::Suspended => $query->where('restriction', TenantRestriction::Suspended),
            TenantView::Archived => $query->where('restriction', TenantRestriction::Archived),
            TenantView::Active => $query->whereNull('restriction')->where('active_until', '>', now()),
            TenantView::Trial => $query->whereNull('restriction')->whereNull('active_until')->where('trial_started_at', '>', $trialCutoff),
            TenantView::TrialEnding => $query->inView(TenantView::Trial)->where('trial_started_at', '<=', now()->subDays(self::TRIAL_DAYS - 7)),
            // Nobody who belongs to it signed in within thirty days; one never entered counts once it is thirty days old.
            TenantView::Dormant => $query->whereNull('restriction')->where('created_at', '<=', now()->subDays(self::DORMANT_DAYS))
                ->whereNotExists(fn (Builder $recent): Builder => $recent->from('tenant_memberships')
                    ->join('users', 'users.id', '=', 'tenant_memberships.user_id')
                    ->whereColumn('tenant_memberships.tenant_id', 'tenants.id')
                    ->where('users.last_login_at', '>', now()->subDays(self::DORMANT_DAYS))),
            TenantView::Expired => $query->whereNull('restriction')->where(fn (EloquentBuilder $expired) => $expired
                ->where('active_until', '<=', now())
                ->orWhere(fn (EloquentBuilder $ended) => $ended->whereNull('active_until')->where('trial_started_at', '<=', $trialCutoff))),
        };
    }

    public function trialEndsAt(): ?CarbonImmutable
    {
        return $this->trial_started_at?->addDays(self::TRIAL_DAYS);
    }

    /** Whole days left in the trial, a started day counting as a day; null outside the trial. */
    public function trialDaysLeft(): ?int
    {
        $trialEndsAt = $this->trialEndsAt();

        if ($trialEndsAt === null || $this->status() !== TenantStatus::Trial) {
            return null;
        }

        return (int) ceil(now()->diffInSeconds($trialEndsAt) / 86400);
    }

    /**
     * @return HasOne<TenantMembership, $this>
     */
    public function ownerMembership(): HasOne
    {
        return $this->hasOne(TenantMembership::class)->whereExists($this->holding(TenantRole::Owner));
    }

    /**
     * @return HasMany<TenantMembership, $this>
     */
    public function membershipsWithRole(TenantRole $role): HasMany
    {
        return $this->hasMany(TenantMembership::class)->whereExists($this->holding($role));
    }

    /**
     * The memberships whose person holds the role in this company, in Spatie's tables.
     *
     * @return Closure(Builder): Builder
     */
    private function holding(TenantRole $role): Closure
    {
        return fn (Builder $roles): Builder => $roles
            ->from('model_has_roles')
            ->join('roles', 'roles.id', '=', 'model_has_roles.role_id')
            ->where('roles.name', $role->value)
            ->whereColumn('model_has_roles.tenant_id', 'tenant_memberships.tenant_id')
            ->whereColumn('model_has_roles.model_id', 'tenant_memberships.user_id')
            ->where('model_has_roles.model_type', (new User)->getMorphClass());
    }

    /**
     * Who at Humetría answers for the company.
     *
     * @return BelongsTo<User, $this>
     */
    public function accountManager(): BelongsTo
    {
        return $this->belongsTo(User::class, 'owner_user_id');
    }

    /**
     * @return HasMany<TenantMembership, $this>
     */
    public function memberships(): HasMany
    {
        return $this->hasMany(TenantMembership::class);
    }

    /**
     * @return HasOne<TenantInvitation, $this>
     */
    public function openInvitation(): HasOne
    {
        // The owner's: member invitations are the owner's to handle, from the company.
        return $this->hasOne(TenantInvitation::class)->open()->forOwner();
    }

    /**
     * @return HasMany<TenantInvitation, $this>
     */
    public function invitations(): HasMany
    {
        return $this->hasMany(TenantInvitation::class);
    }

    /**
     * @return array<string, string>
     */
    protected function casts(): array
    {
        return [
            'type' => TenantType::class,
            'trial_started_at' => 'immutable_datetime',
            'active_until' => 'immutable_datetime',
            'restriction' => TenantRestriction::class,
            'restricted_at' => 'immutable_datetime',
            'last_access_at' => 'immutable_datetime',
            'has_module_rows' => 'boolean',
            'is_demo' => 'boolean',
            'reply_to_confirmed_at' => 'immutable_datetime',
            'logo_width' => 'integer',
            'logo_height' => 'integer',
            'logo_dark_width' => 'integer',
            'logo_dark_height' => 'integer',
            'min_group' => 'integer',
            'owner_user_id' => 'integer',
            'seats_used' => 'integer',
            'seats_amount' => 'integer',
        ];
    }
}
