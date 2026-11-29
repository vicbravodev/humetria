<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Http\Impersonation;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Foundation\Http\FormRequest;

/**
 * Opening modo tableta signs whoever asks out of the panel on that device: never while a staff member works as the owner,
 * whose own session it would end. Otherwise, whoever manages the survey.
 */
final class StartKioskRequest extends FormRequest
{
    use ManagesSurvey {
        authorize as managesSurvey;
    }

    public function authorize(SurveyAccess $access, Impersonation $impersonation): bool
    {
        return $this->managesSurvey($access) && ! $impersonation->isActive();
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }
}
