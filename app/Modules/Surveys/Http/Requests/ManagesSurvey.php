<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Models\User;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\SurveyAccess;

/**
 * The authorization of every request that changes one survey (the {survey} of the route), before its rules: a survey the
 * person cannot see is a 404, the same as another company's; one they see but do not manage, a 403.
 */
trait ManagesSurvey
{
    private ?Survey $managedSurvey = null;

    public function authorize(SurveyAccess $access): bool
    {
        $user = $this->user();
        $id = $this->route('survey');
        if (! $user instanceof User || ! is_string($id)) {
            return false;
        }

        $this->managedSurvey = $access->visible($user)->findOrFail($id);

        return $access->canManage($user, $this->managedSurvey);
    }

    public function survey(): Survey
    {
        return $this->managedSurvey ?? abort(404);
    }

    /**
     * The tab of applications the detail of the survey was on (`?status=`), to go back to it; nothing for the default tab
     * or one that does not exist.
     *
     * @return array<string, string>
     */
    public function detailTab(): array
    {
        $status = $this->query('status');

        return is_string($status) && in_array($status, ['open', 'scheduled', 'closed'], true) ? ['status' => $status] : [];
    }
}
