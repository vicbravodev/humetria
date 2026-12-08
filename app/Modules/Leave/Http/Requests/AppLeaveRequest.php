<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Requests;

use Carbon\CarbonImmutable;
use Illuminate\Foundation\Http\FormRequest;

/**
 * What the person asks for from the app (contract docs/api/jornada.md §3.2 and §3.3): the first and the last day, the leave
 * type when it is not vacations, and an optional note. Whose request it is comes from the app's session, never the body.
 */
final class AppLeaveRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'startsOn' => ['required', 'date_format:Y-m-d'],
            'endsOn' => ['required', 'date_format:Y-m-d', 'after_or_equal:startsOn'],
            'leaveTypeId' => ['nullable', 'uuid'],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function startsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('startsOn')->toString());
    }

    public function endsOn(): CarbonImmutable
    {
        return CarbonImmutable::parse($this->string('endsOn')->toString());
    }

    public function typeId(): ?string
    {
        $id = $this->string('leaveTypeId')->toString();

        return $id === '' ? null : $id;
    }

    public function note(): string
    {
        return $this->string('note')->toString();
    }
}
