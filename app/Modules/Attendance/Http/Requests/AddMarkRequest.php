<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\CorrectMarkDirectly;
use App\Modules\Attendance\Enums\MarkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/** RH adds a mark a person forgot: its type, its local time and always a note. */
final class AddMarkRequest extends FormRequest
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
        return [
            'type' => ['required', Rule::in(array_column(MarkType::cases(), 'value'))],
            'at' => ['required', 'date_format:Y-m-d H:i'],
            'note' => ['required', 'string', 'min:'.CorrectMarkDirectly::MIN_NOTE, 'max:500'],
        ];
    }

    /**
     * `type` is «tipo de cuenta» elsewhere: here it is the kind of mark.
     *
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return ['type' => 'tipo de marca'];
    }

    public function type(): MarkType
    {
        return MarkType::from($this->string('type')->toString());
    }

    public function at(): string
    {
        return $this->string('at')->toString();
    }

    public function note(): string
    {
        return $this->string('note')->toString();
    }
}
