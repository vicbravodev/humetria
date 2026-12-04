<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\DisputeWeek;
use App\Modules\Attendance\Enums\MarkType;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * A step at the center's tablet after the PIN (criterio 5.5): the ticket the last answer handed out, and what the step needs: the
 * version of the agreement read, the mark, the week (`current` or `previous`, the last one over by default), the digest of the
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
                'attendance.device.kiosk.badge.accept' => ['version' => ['required', 'integer', 'min:1']],
                'attendance.device.kiosk.badge.mark' => ['type' => ['required', Rule::enum(MarkType::class)]],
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

    public function version(): int
    {
        return $this->integer('version');
    }

    public function type(): MarkType
    {
        return $this->enum('type', MarkType::class) ?? MarkType::Start;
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
