<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The member a survey the person manages is shared with. Whether they can view surveys is ShareSurvey's to check. */
final class ShareSurveyRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['user_id' => ['required', 'integer']];
    }

    public function userId(): int
    {
        return $this->integer('user_id');
    }
}
