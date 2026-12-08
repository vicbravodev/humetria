<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\DisputeWeek;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;

/**
 * The app answers a week (contract docs/api/jornada.md §1.2): first the answer the person gives on the week they read (its
 * digest, and the reason of a dispute), then the pending acta and the phone's signature of its hash. The person is the app's
 * session, never the body.
 */
final class AppWeekAnswerRequest extends FormRequest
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
        return $this->routeIs('attendance.app.week.challenge') ? [
            'answer' => ['required', Rule::in(['confirm', 'dispute'])],
            'digest' => ['required', 'string', 'regex:/\A[0-9a-f]{64}\z/'],
            'reason' => ['required_if:answer,dispute', 'prohibited_unless:answer,dispute', 'string', 'min:'.DisputeWeek::MIN_REASON, 'max:'.DisputeWeek::MAX_REASON],
        ] : [
            'pending' => ['required', 'uuid'],
            'signature' => ['required', 'string', 'max:200'],
        ];
    }

    /**
     * The answer as the acta writes it (WeekSignableSource): confirm with the digest read, or dispute with it and the reason.
     *
     * @return array<string, string>
     */
    public function answer(): array
    {
        return $this->string('answer')->toString() === 'dispute'
            ? ['answer' => 'dispute', 'reason' => $this->string('reason')->trim()->toString(), 'digest' => $this->string('digest')->toString()]
            : ['answer' => 'confirm', 'digest' => $this->string('digest')->toString()];
    }

    public function pendingId(): string
    {
        return $this->string('pending')->toString();
    }

    public function signature(): string
    {
        return $this->string('signature')->toString();
    }
}
