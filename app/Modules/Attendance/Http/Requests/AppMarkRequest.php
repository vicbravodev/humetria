<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use LogicException;

/**
 * The app marks (contract docs/api/marcar.md §2): what (`type`), the challenge and the phone's signature of it, and, as the
 * phone gave them, the code of the center's screen (`qr`) and its position (`latitude`, `longitude` and `accuracy` in meters,
 * all three or none). The signature is the credential, checked by the controller; the time is never read from here.
 */
final class AppMarkRequest extends FormRequest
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
            'type' => ['required', Rule::enum(MarkType::class)],
            'challenge' => ['required', 'string', 'max:100'],
            'signature' => ['required', 'string', 'max:200'],
            'qr' => ['nullable', 'string', 'max:128'],
            'position' => ['nullable', 'array:latitude,longitude,accuracy'],
            'position.latitude' => ['required_with:position', 'numeric', 'between:-90,90'],
            'position.longitude' => ['required_with:position', 'numeric', 'between:-180,180'],
            'position.accuracy' => ['required_with:position', 'numeric', 'min:0'],
        ];
    }

    public function type(): MarkType
    {
        // Validated as required and one of the types.
        return $this->enum('type', MarkType::class) ?? throw new LogicException('The type was not validated.');
    }

    public function qr(): ?string
    {
        return $this->filled('qr') ? $this->string('qr')->toString() : null;
    }

    public function position(): ?Position
    {
        return $this->filled('position') ? new Position($this->float('position.latitude'), $this->float('position.longitude'), $this->float('position.accuracy')) : null;
    }
}
