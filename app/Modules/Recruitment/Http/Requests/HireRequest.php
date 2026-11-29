<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Organization\Data\NewHireData;
use App\Modules\Recruitment\Models\Application;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Contratar» is managing vacancies, as making the offer is. An application of another company is a 404. It sends the sex
 * RH records for the person and the area, prefilled from the vacancy: HireApplicant decides when each is required.
 */
final class HireRequest extends FormRequest
{
    private ?Application $application = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $application = $this->route('application');
        $this->application = (is_string($application) ? Application::query()->whereKey($application)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'gender' => ['nullable', 'string', Rule::in(array_keys(NewHireData::genders()))],
            'area' => ['nullable', 'string', 'max:120'],
        ];
    }

    /**
     * `gender` is «género» everywhere else (lang/es/validation.php): «Contratar» asks it as «Sexo».
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['gender' => 'sexo'];
    }

    public function gender(): ?string
    {
        return $this->filled('gender') ? $this->string('gender')->toString() : null;
    }

    public function area(): ?string
    {
        return $this->filled('area') ? $this->string('area')->squish()->toString() : null;
    }

    public function application(): Application
    {
        return $this->application ?? abort(404);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
