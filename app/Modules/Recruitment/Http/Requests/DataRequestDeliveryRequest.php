<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Http\Requests;

use App\Modules\Recruitment\Models\DataRequest;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * «Registrar entrega por otro medio»: whoever attends the privacy of candidates, of an answered request whose answer has not
 * reached the person (another company's, or one not answered yet, is a 404). How, and the day: from the day it was answered
 * to today.
 */
final class DataRequestDeliveryRequest extends FormRequest
{
    private ?DataRequest $dataRequest = null;

    public function authorize(): bool
    {
        if ($this->user()?->can('manage-candidate-privacy') !== true) {
            return false;
        }

        $id = $this->route('request');
        $this->dataRequest = (is_string($id) ? DataRequest::query()->where('status', 'answered')->whereNull('delivered_at')->whereKey($id)->first() : null) ?? abort(404);

        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $zone = config()->string('app.display_timezone');
        // Never before it was answered: the day of the answer in Mexico (authorize() found the request).
        $answered = ($this->dataRequest->answered_at ?? CarbonImmutable::now())->setTimezone($zone)->toDateString();

        return [
            'note' => ['required', 'string', 'max:500'],
            'delivered_on' => ['required', 'date_format:Y-m-d', 'before_or_equal:'.CarbonImmutable::now($zone)->toDateString(), 'after_or_equal:'.$answered],
        ];
    }

    public function dataRequest(): DataRequest
    {
        return $this->dataRequest ?? abort(404);
    }

    public function note(): string
    {
        return $this->string('note')->trim()->toString();
    }

    /** The day it was delivered, at its start in Mexico. */
    public function deliveredOn(): CarbonImmutable
    {
        return CarbonImmutable::createFromFormat('Y-m-d', $this->string('delivered_on')->toString(), config()->string('app.display_timezone'))?->startOfDay()->utc() ?? abort(422);
    }

    public function userId(): int
    {
        return $this->user()->id ?? abort(403);
    }
}
