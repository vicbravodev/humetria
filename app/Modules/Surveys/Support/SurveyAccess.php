<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

use App\Models\User;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Models\SurveyShare;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use App\Modules\Tenancy\Contracts\MemberLookup;
use Illuminate\Database\Eloquent\Builder;

/**
 * The only rule of who sees and who manages a survey of the current company. The owner of the company and whoever has
 * view-all-surveys see every one; anyone else with view-surveys, the ones they made and the ones shared with them. Managing
 * asks for seeing it, manage-surveys and, besides, being the owner of the company, its creator or having it shared: view-all-surveys
 * only lets see. A survey whose creator left has no creator, and stays for those who see every one.
 */
final readonly class SurveyAccess
{
    public function __construct(private CurrentTenant $tenant, private MemberLookup $members) {}

    /** @return Builder<Survey> */
    public function visible(User $user): Builder
    {
        $permissions = $this->permissionsOf($user);
        // Whoever sees every survey anyway is not asked whether they own the company.
        $owner = in_array('view-surveys', $permissions, true) && ! in_array('view-all-surveys', $permissions, true) && $this->isOwner($user);

        return $this->visibleWith($permissions, $owner, $user);
    }

    /**
     * The surveys the person sees, each with `manageable` (whether they manage it), deciding the grants once and not per
     * survey: for a list.
     *
     * @return Builder<Survey>
     */
    public function visibleWithManage(User $user): Builder
    {
        $permissions = $this->permissionsOf($user);
        $owner = $this->isOwner($user);
        $query = $this->visibleWith($permissions, $owner, $user)->select('surveys.*');

        if (! in_array('manage-surveys', $permissions, true)) {
            return $query->selectRaw('false as manageable');
        }

        return $owner
            ? $query->selectRaw('true as manageable')
            : $query->selectRaw('(surveys.owner_user_id = ? or exists (select 1 from survey_shares where survey_shares.survey_id = surveys.id and survey_shares.user_id = ?)) as manageable', [$user->id, $user->id]);
    }

    public function canSee(User $user, Survey $survey): bool
    {
        return $this->visible($user)->whereKey($survey->getKey())->exists();
    }

    public function canManage(User $user, Survey $survey): bool
    {
        return $this->canSee($user, $survey)
            && in_array('manage-surveys', $this->permissionsOf($user), true)
            && ($this->isOwner($user) || $this->ownOrShared(Survey::query()->whereKey($survey->getKey()), $user)->exists());
    }

    /**
     * @param  list<string>  $permissions
     * @return Builder<Survey>
     */
    private function visibleWith(array $permissions, bool $owner, User $user): Builder
    {
        $query = Survey::query();

        if (! in_array('view-surveys', $permissions, true)) {
            return $query->whereRaw('false');
        }

        return in_array('view-all-surveys', $permissions, true) || $owner ? $query : $this->ownOrShared($query, $user);
    }

    /**
     * @param  Builder<Survey>  $query
     * @return Builder<Survey>
     */
    private function ownOrShared(Builder $query, User $user): Builder
    {
        return $query->where(fn (Builder $mine) => $mine
            ->where('owner_user_id', $user->id)
            ->orWhereIn('id', SurveyShare::query()->select('survey_id')->where('user_id', $user->id)));
    }

    /** @return list<string> */
    private function permissionsOf(User $user): array
    {
        return $this->members->permissionsOf($this->tenant->id(), $user->id);
    }

    private function isOwner(User $user): bool
    {
        return $this->members->isOwner($this->tenant->id(), $user->id);
    }
}
