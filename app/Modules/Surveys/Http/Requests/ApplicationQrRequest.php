<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use App\Models\User;
use App\Modules\Surveys\Models\Survey;
use App\Modules\Surveys\Support\SurveyAccess;
use Illuminate\Foundation\Http\FormRequest;

/** The QR of an application: for whoever sees its survey; any other survey, of this company or another, is a 404. */
final class ApplicationQrRequest extends FormRequest
{
    private ?Survey $seen = null;

    public function authorize(SurveyAccess $access): bool
    {
        $user = $this->user();
        $id = $this->route('survey');
        if (! $user instanceof User || ! is_string($id)) {
            return false;
        }
        $this->seen = $access->visible($user)->findOrFail($id);

        return true;
    }

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [];
    }

    public function survey(): Survey
    {
        return $this->seen ?? abort(404);
    }
}
