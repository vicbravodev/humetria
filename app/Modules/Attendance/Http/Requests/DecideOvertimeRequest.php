<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Http\Requests;

use App\Modules\Attendance\Actions\DecideOvertime;
use App\Modules\Attendance\Enums\OvertimeVerdict;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * RH authorizes, or not, days with overtime (criterio 2.10): each day of `days` with the minutes RH read, at most a page of
 * them and never the same day of a person twice, one decision and its reason.
 */
final class DecideOvertimeRequest extends FormRequest
{
    public const int MAX_DAYS = 50; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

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
            'days' => ['required', 'array', 'list', 'max:'.self::MAX_DAYS],
            'days.*.employee_id' => ['required', 'uuid'],
            'days.*.date' => ['required', 'date_format:Y-m-d'],
            'days.*.minutes' => ['required', 'integer', 'min:1'],
            'decision' => ['required', Rule::enum(OvertimeVerdict::class)],
            'reason' => ['required', 'string', 'min:'.DecideOvertime::MIN_REASON, 'max:500'],
        ];
    }

    /**
     * @return list<callable(Validator): void>
     */
    public function after(): array
    {
        return [function (Validator $validator): void {
            $keys = array_map(fn (array $day): string => "{$day['employee_id']}|{$day['date']}", $this->days());

            if (count($keys) !== count(array_unique($keys))) {
                $validator->errors()->add('days', 'El mismo día de una persona va dos veces.');
            }
        }];
    }

    /**
     * @return list<array{employee_id: string, date: string, minutes: int}>
     */
    public function days(): array
    {
        return array_map(fn (int|string $place): array => [
            'employee_id' => $this->string("days.{$place}.employee_id")->toString(),
            'date' => $this->string("days.{$place}.date")->toString(),
            'minutes' => $this->integer("days.{$place}.minutes"),
        ], array_keys($this->array('days')));
    }

    public function verdict(): OvertimeVerdict
    {
        return $this->enum('decision', OvertimeVerdict::class) ?? OvertimeVerdict::Authorized;
    }

    public function reason(): string
    {
        return $this->string('reason')->toString();
    }
}
