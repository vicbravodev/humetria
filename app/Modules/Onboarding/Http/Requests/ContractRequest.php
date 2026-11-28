<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Http\Requests;

use App\Modules\Onboarding\Models\OnboardingFile;
use App\Modules\Onboarding\Support\ContractTerms;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * «Completar contrato»: what RH writes on a file's contract of art. 25 LFT, every field optional (blank: what the offer
 * says). Whoever reviews the documents; a file of another company is a 404.
 */
final class ContractRequest extends FormRequest
{
    private ?OnboardingFile $file = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('review-onboarding-documents') !== true) {
            return false;
        }

        $file = $this->route('file');
        $this->file = (is_string($file) ? OnboardingFile::query()->find($file) : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'contract_type' => ['nullable', Rule::in(ContractTerms::CONTRACT_TYPES)],
            'ends_on' => ['nullable', 'date_format:Y-m-d'],
            'probation_days' => ['nullable', 'integer', 'min:0'],
            'management_or_specialist' => ['nullable', 'boolean'],
            'services' => ['nullable', 'string', 'max:2000'],
            'schedule' => ['nullable', 'string', 'max:2000'],
            'salary' => ['nullable', 'regex:/^\d{1,9}(\.\d{1,2})?$/', 'not_regex:/^0+(\.0+)?$/'],
            'salary_unit' => ['nullable', 'required_with:salary', Rule::in(ContractTerms::SALARY_UNITS)],
            'pay_day' => ['nullable', 'string', 'max:200'],
            'pay_place' => ['nullable', 'string', 'max:200'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return ['salary.regex' => 'Escribe el salario en pesos, con hasta dos decimales.', 'salary.not_regex' => 'Escribe el salario en pesos, con hasta dos decimales.'];
    }

    public function onboardingFile(): OnboardingFile
    {
        return $this->file ?? abort(404);
    }

    public function terms(): ContractTerms
    {
        return new ContractTerms(
            contractType: $this->text('contract_type'),
            endsOn: $this->filled('ends_on') ? CarbonImmutable::parse($this->string('ends_on')->toString()) : null,
            probationDays: $this->filled('probation_days') ? $this->integer('probation_days') : null,
            managementOrSpecialist: $this->filled('management_or_specialist') ? $this->boolean('management_or_specialist') : null,
            services: $this->text('services'),
            schedule: $this->text('schedule'),
            salaryCents: $this->filled('salary') ? (int) round($this->float('salary') * 100) : null,
            salaryUnit: $this->text('salary_unit'),
            payDay: $this->text('pay_day'),
            payPlace: $this->text('pay_place'),
        );
    }

    /** A field as written, trimmed; null when blank. */
    private function text(string $key): ?string
    {
        $value = $this->string($key)->trim()->toString();

        return $value === '' ? null : $value;
    }
}
