<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Http\Impersonation;
use App\Models\User;
use App\Modules\Sso\Contracts\SsoSession;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Opening modo tableta signs whoever asks out of the panel on that device: never while a staff member works as the owner,
 * whose own session it would end, nor from a session that came in by single sign-on, whose provider would let the next
 * person at the tablet back in without a password. Otherwise, whoever manages the survey.
 */
final class StartKioskRequest extends FormRequest
{
    use ManagesSurvey {
        authorize as managesSurvey;
    }

    public function authorize(SurveyAccess $access, Impersonation $impersonation, SsoSession $sso): bool
    {
        $user = $this->user();

        return $this->managesSurvey($access) && ! $impersonation->isActive() && $user instanceof User && ! $sso->signedIn($user->id);
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
