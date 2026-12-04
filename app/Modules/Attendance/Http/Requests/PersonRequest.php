<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;

/** RH's page of one person: owner, hr and viewer read it. The week is any date of it; one that is not falls back to the last that ended. */
final class PersonRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('view-attendance') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [];
    }

    public function week(): string
    {
        return $this->string('week')->limit(10, '')->toString();
    }

    public function canManage(): bool
    {
        return $this->user()?->can('manage-attendance') === true;
    }
}
