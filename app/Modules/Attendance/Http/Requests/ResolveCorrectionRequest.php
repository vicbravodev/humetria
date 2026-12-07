<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\RequestCorrection;
use App\Modules\Attendance\Actions\ResolveCorrection;
use Illuminate\Foundation\Http\FormRequest;

/**
 * RH decides requests of a person to correct their record, those of a day together: each of `decisions` approved or not. A
 * note may go with an approval; with a rejection it is required: the person reads it.
 */
final class ResolveCorrectionRequest extends FormRequest
{
    public function authorize(): bool
    {
        return $this->user()?->can('manage-attendance') === true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $rejecting = in_array(false, $this->decisions(), true);

        return [
            'decisions' => ['required', 'array', 'list', 'max:'.RequestCorrection::MAX_PENDING],
            'decisions.*.id' => ['required', 'uuid', 'distinct'],
            'decisions.*.approve' => ['required', 'boolean'],
            'note' => [$rejecting ? 'required' : 'nullable', 'string', 'min:'.ResolveCorrection::MIN_NOTE, 'max:500'],
        ];
    }

    /**
     * @return array<string, bool> whether each request is approved, by its id
     */
    public function decisions(): array
    {
        $decisions = [];

        foreach (array_keys($this->array('decisions')) as $place) {
            $decisions[$this->string("decisions.{$place}.id")->toString()] = $this->boolean("decisions.{$place}.approve");
        }

        return $decisions;
    }

    public function note(): ?string
    {
        return $this->filled('note') ? $this->string('note')->toString() : null;
    }
}
