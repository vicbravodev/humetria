<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/** The new last day (a date in Mexico's time) of an application of a survey the person manages. */
final class ExtendApplicationRequest extends FormRequest
{
    use ManagesSurvey;

    /** @return array<string, mixed> */
    public function rules(): array
    {
        return ['closes_on' => ['required', 'date_format:Y-m-d']];
    }

    public function closesOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('closes_on')->toString());
    }
}
