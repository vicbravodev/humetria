<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use App\Modules\Attendance\Enums\LunchRule;
use App\Modules\Attendance\Enums\ShiftType;
use App\Modules\Attendance\Enums\WorkMode;
use App\Modules\Tenancy\Contracts\Timezones;
use Carbon\CarbonImmutable;
use Closure;
use Illuminate\Validation\Rule;

/**
 * An agreed weekly schedule as RH's form sends it (criterio 2.6), for the requests that take one: their kind of shift, where
 * they work and the minutes of each ISO weekday, 1 Monday to 7 Sunday, all seven and no other: 0 is a rest day, and one at least
 * (art. 69), 720 (12 h, art. 68) the most; and, optionally, the minute of the day each weekday starts, the minutes of lunch of
 * each working day apart from those of work (0 to 240; blank for none set) and how they count (LunchRule; a continuous day
 * when none comes, a discontinuous one only past an hour) and the day it starts to apply (today when
 * none comes; from 2000 to a year ahead, so a date in the past can correct the record). Rule::in, not Rule::enum: the enum rule ignores the custom messages of lang/es/validation.php.
 */
trait ScheduleInput
{
    /**
     * @return array<string, mixed>
     */
    private function scheduleRules(): array
    {
        $weekdays = ['1', '2', '3', '4', '5', '6', '7'];

        return [
            'shift_type' => ['required', Rule::in(array_column(ShiftType::cases(), 'value'))],
            'work_mode' => ['required', Rule::in(array_column(WorkMode::cases(), 'value'))],
            'valid_from' => ['nullable', 'date_format:Y-m-d', 'after_or_equal:2000-01-01', 'before_or_equal:'.CarbonImmutable::now(resolve(Timezones::class)->forTenant())->addYear()->toDateString()],
            'minutes' => ['required', 'array:'.implode(',', $weekdays), 'required_array_keys:'.implode(',', $weekdays), $this->restDay(...)],
            'minutes.*' => ['required', 'integer', 'between:0,720'],
            // The optional start time of each weekday, in minutes from midnight; a blank one is a day with none.
            'starts' => ['nullable', 'array:'.implode(',', $weekdays)],
            'starts.*' => ['nullable', 'integer', 'between:0,1439'],
            'lunch_minutes' => ['nullable', 'integer', 'between:0,240'],
            'lunch_rule' => ['nullable', Rule::in(array_column(LunchRule::cases(), 'value')), $this->discontinuousLunch(...)],
        ];
    }

    /**
     * Art. 69: a day of rest for each six of work, so at least one weekday at 0 (criterio 2.5).
     *
     * @param  Closure(string): mixed  $fail
     */
    private function restDay(string $attribute, mixed $value, Closure $fail): void
    {
        if (is_array($value) && array_filter($value, fn (mixed $minutes): bool => in_array($minutes, [0, '0'], true)) === []) {
            $fail('Deja al menos un día de descanso a la semana: la ley lo exige por cada seis de trabajo (art. 69).');
        }
    }

    /**
     * A discontinuous day has more than an hour of lunch the person may use freely (II.1o.T. J/42): an hour or less is a
     * continuous one, whose half hour counts (criterio 2.6, «Comida»).
     *
     * @param  Closure(string): mixed  $fail
     */
    private function discontinuousLunch(string $attribute, mixed $value, Closure $fail): void
    {
        if ($value === LunchRule::Discontinuous->value && $this->filled('lunch_minutes') && $this->integer('lunch_minutes') <= LunchRule::CONTINUOUS_MAXIMUM) {
            $fail('Una jornada discontinua tiene más de una hora de comida: con una hora o menos es continua y su media hora cuenta como trabajada.');
        }
    }

    public function shiftType(): ShiftType
    {
        return $this->enum('shift_type', ShiftType::class) ?? ShiftType::Day;
    }

    public function workMode(): WorkMode
    {
        return $this->enum('work_mode', WorkMode::class) ?? WorkMode::Onsite;
    }

    /** The day the schedule starts to apply; null for today. */
    public function validFrom(): ?CarbonImmutable
    {
        return $this->filled('valid_from') ? CarbonImmutable::parse($this->string('valid_from')->toString()) : null;
    }

    /** How the lunch counts; null when RH set no lunch, a continuous day when it set one without saying. */
    public function lunchRule(): ?LunchRule
    {
        return $this->filled('lunch_minutes') ? ($this->enum('lunch_rule', LunchRule::class) ?? LunchRule::Continuous) : null;
    }

    /** The minutes of lunch of each working day, apart from those of work; null when RH set none (0 is no lunch). */
    public function lunchMinutes(): ?int
    {
        return $this->filled('lunch_minutes') ? $this->integer('lunch_minutes') : null;
    }

    /**
     * @return array<int, int|null>|null the start time of each ISO weekday, or null when RH set none at all
     */
    public function startsByWeekday(): ?array
    {
        $starts = [];
        foreach (range(1, 7) as $weekday) {
            $starts[$weekday] = $this->filled("starts.{$weekday}") ? $this->integer("starts.{$weekday}") : null;
        }

        return array_filter($starts, fn (?int $start): bool => $start !== null) === [] ? null : $starts;
    }

    /**
     * @return array<int, int> minutes by ISO weekday
     */
    public function minutesByWeekday(): array
    {
        $minutes = [];
        foreach (range(1, 7) as $weekday) {
            $minutes[$weekday] = $this->integer("minutes.{$weekday}");
        }

        return $minutes;
    }
}
