<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Application;
use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\OfferTerms;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * The terms of an offer, for «Hacer oferta» on an application or «Hacer una versión nueva» of an offer: the pay in pesos,
 * the first day and the last day to answer (days of the company's clock), the contract and its probation (30 days at most,
 * 180 for a management or specialist post). It is managing vacancies; an application or offer of another company is a 404.
 */
final class OfferRequest extends FormRequest
{
    public const array CONTRACT_TYPES = ['indefinite', 'fixed_term', 'specific_work', 'seasonal', 'initial_training'];

    private ?Application $application = null;

    private ?Offer $offer = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $application = $this->route('application');
        $offer = $this->route('offer');
        $this->application = is_string($application) ? Application::query()->find($application) ?? abort(404) : null;
        $this->offer = is_string($offer) ? Offer::query()->find($offer) ?? abort(404) : null;

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();

        return [
            'salary' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'salary_unit' => ['required', Rule::in(['MONTH', 'DAY', 'HOUR'])],
            'start_on' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
            'contract_type' => ['required', Rule::in(self::CONTRACT_TYPES)],
            'probation_days' => ['required', 'integer', 'min:0', 'max:'.OfferTerms::SPECIALIST_PROBATION_DAYS],
            'management_or_specialist' => ['boolean'],
            'conditions' => ['nullable', 'string', 'max:2000'],
            'expires_on' => ['required', 'date_format:Y-m-d', "after_or_equal:{$today}"],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'start_on.after_or_equal' => 'Elige un día de inicio que aún no pase.',
            'expires_on.after_or_equal' => 'Elige un día de vencimiento que aún no pase.',
            'probation_days.max' => 'El periodo de prueba es de 180 días a lo más, y solo en un puesto de dirección o especializado.',
        ];
    }

    /**
     * @return list<Closure(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            if (! $validator->errors()->has('probation_days') && $this->integer('probation_days') > OfferTerms::PROBATION_DAYS && ! $this->boolean('management_or_specialist')) {
                $validator->errors()->add('probation_days', 'El periodo de prueba es de 30 días a lo más; hasta 180 solo en un puesto de dirección o especializado (art. 39-A LFT).');
            }
        }];
    }

    public function application(): Application
    {
        return $this->application ?? abort(404);
    }

    public function offer(): Offer
    {
        return $this->offer ?? abort(404);
    }

    public function terms(): OfferTerms
    {
        return new OfferTerms(
            salaryCents: (int) round($this->float('salary') * 100),
            salaryUnit: $this->string('salary_unit')->toString(),
            startOn: CarbonImmutable::parse($this->string('start_on')->toString()),
            contractType: $this->string('contract_type')->toString(),
            probationDays: $this->integer('probation_days'),
            managementOrSpecialist: $this->boolean('management_or_specialist'),
            conditions: $this->filled('conditions') ? $this->string('conditions')->trim()->toString() : null,
            expiresAt: OfferTerms::endOf($this->string('expires_on')->toString()),
        );
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
