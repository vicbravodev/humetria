<?php

declare(strict_types=1);

namespace App\Modules\Organization\Http\Requests;

use App\Modules\Organization\Actions\CreateSignupLink;
use App\Modules\Organization\Models\Area;
use App\Modules\Organization\Models\SignupLink;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Contracts\Validation\Validator;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Gate;

/**
 * A new signup link: the work center it registers people in (in use, with no live link), the area they all go to (or none,
 * and RH sets it on approving), and the keyword the form asks (one word, said in person), if any.
 */
final class SignupLinkRequest extends FormRequest
{
    public function authorize(): bool
    {
        return Gate::allows('manage-organization');
    }

    /**
     * @return array<string, list<string>>
     */
    public function rules(): array
    {
        return [
            'work_center_id' => ['required', 'uuid'],
            'area_id' => ['nullable', 'uuid'],
            'keyword' => ['nullable', 'string', 'regex:/^[\pL\pN]{3,20}$/u'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'work_center_id.uuid' => CreateSignupLink::CENTER_TAKEN,
            'keyword.regex' => 'Usa una sola palabra de 3 a 20 letras o números, sin espacios ni signos.',
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(WorkCenters $workCenters): array
    {
        return [function (Validator $validator) use ($workCenters): void {
            $center = $this->string('work_center_id')->toString();

            if (! $validator->errors()->has('work_center_id') && ($workCenters->findActive($center) === null || SignupLink::query()->where('work_center_id', $center)->whereNull('closed_at')->exists())) {
                $validator->errors()->add('work_center_id', CreateSignupLink::CENTER_TAKEN);
            }

            if ($this->areaId() !== null && ! $validator->errors()->has('area_id') && ! Area::query()->whereKey($this->areaId())->exists()) {
                $validator->errors()->add('area_id', 'Elige un área de la empresa.');
            }
        }];
    }

    protected function prepareForValidation(): void
    {
        $this->merge(['keyword' => $this->filled('keyword') ? mb_strtoupper(trim($this->string('keyword')->toString())) : null]);
    }

    public function areaId(): ?string
    {
        return $this->filled('area_id') ? $this->string('area_id')->toString() : null;
    }

    public function keyword(): ?string
    {
        return $this->filled('keyword') ? $this->string('keyword')->toString() : null;
    }
}
