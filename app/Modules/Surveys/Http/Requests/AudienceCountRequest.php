<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** The work centers and areas a roster of a survey the person manages would invite, to count them; none of either is everyone. */
final class AudienceCountRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return [
            'work_center_ids' => ['array'],
            'work_center_ids.*' => ['uuid'],
            'area_ids' => ['array'],
            'area_ids.*' => ['uuid'],
        ];
    }

    /** @return array{work_center_ids: list<string>, area_ids: list<string>} */
    public function audience(): array
    {
        return ['work_center_ids' => $this->ids('work_center_ids'), 'area_ids' => $this->ids('area_ids')];
    }

    /** @return list<string> */
    private function ids(string $key): array
    {
        $ids = $this->input($key);

        return is_array($ids) ? array_values(array_filter($ids, is_string(...))) : [];
    }
}
