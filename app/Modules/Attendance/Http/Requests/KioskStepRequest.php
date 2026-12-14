<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Data\Position;
use App\Modules\Attendance\Enums\MarkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A step at the center's tablet after the PIN (criterio 5.5): the ticket the last answer handed out, and what the step needs: the
 * mark and where the tablet is, the week (`current` or `previous`, the last one over by default), the digest of the
 * week read and the reason to dispute it. The screen's cookie authorizes the request.
 */
final class KioskStepRequest extends FormRequest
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
            'ticket' => ['required', 'string', 'max:64'],
            ...match ($this->route()?->getName()) {
                'attendance.device.kiosk.badge.mark' => [
                    'type' => ['required', Rule::enum(MarkType::class)],
                    // Where the tablet is at the mark (Victor, 2026-12-10): none is a refusal, not an invalid request.
                    'lat' => ['nullable', 'required_with:lng,accuracy', 'numeric', 'between:-90,90'],
                    'lng' => ['nullable', 'required_with:lat,accuracy', 'numeric', 'between:-180,180'],
                    'accuracy' => ['nullable', 'required_with:lat,lng', 'numeric', 'min:0'],
                ],
                'attendance.device.kiosk.badge.week' => ['which' => ['sometimes', Rule::in(['current', 'previous'])]],
                'attendance.device.kiosk.badge.confirm' => self::answer(),
                'attendance.device.kiosk.badge.dispute' => [...self::answer(), 'reason' => ['required', 'string', 'min:'.DisputeWeek::MIN_REASON, 'max:1000']],
                default => [],
            },
        ];
    }

    public function ticket(): string
    {
        return $this->string('ticket')->toString();
    }

    public function type(): MarkType
    {
        return $this->enum('type', MarkType::class) ?? MarkType::Start;
    }

    /** Where the tablet read itself at the mark; null when it gave nothing. */
    public function position(): ?Position
    {
        return $this->filled('lat') ? new Position($this->float('lat'), $this->float('lng'), $this->float('accuracy')) : null;
    }

    public function current(): bool
    {
        return $this->input('which') === 'current';
    }

    public function digest(): string
    {
        return $this->string('digest')->toString();
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }

    /** @return array<string, list<mixed>> */
    private static function answer(): array
    {
        return [
            'which' => ['required', Rule::in(['current', 'previous'])],
            'digest' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
        ];
    }
}
