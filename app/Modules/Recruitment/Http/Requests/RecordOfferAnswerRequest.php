<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\Offer;
use App\Modules\Recruitment\Support\OfferAnswerData;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;

/**
 * «Registrar aceptación a mano»: the candidate answered by phone or on paper. Which answer, the day of the company's clock
 * (not after today), and the signed letter if there is one (its content is checked when it is kept). It is managing
 * vacancies; an offer of another company is a 404.
 */
final class RecordOfferAnswerRequest extends FormRequest
{
    private ?Offer $offer = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-vacancies') !== true) {
            return false;
        }

        $offer = $this->route('offer');
        $this->offer = (is_string($offer) ? Offer::query()->whereKey($offer)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();

        return [
            'accept' => ['required', 'boolean'],
            'answered_on' => ['required', 'date_format:Y-m-d', "before_or_equal:{$today}"],
            'letter' => ['nullable', 'file', 'max:10240'],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'answered_on.before_or_equal' => 'Elige un día que ya haya pasado o el de hoy.',
            'letter.max' => 'La carta debe pesar como máximo 10 MB.',
        ];
    }

    public function offer(): Offer
    {
        return $this->offer ?? abort(404);
    }

    public function answer(): OfferAnswerData
    {
        $letter = $this->file('letter');

        return new OfferAnswerData(
            accept: $this->boolean('accept'),
            answeredOn: CarbonImmutable::parse($this->string('answered_on')->toString(), config()->string('app.display_timezone')),
            letter: $letter instanceof UploadedFile ? $letter : null,
        );
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
