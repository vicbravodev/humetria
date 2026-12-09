<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/**
 * The person's day as their start shows it, from the tool that keeps it: where they work and the clock of that center, what
 * was agreed for today (null on a rest day or with no schedule; its lunch apart from the minutes of work and how much of
 * it counts as worked, null if RH set none), the marks they made (type, the time of where it was taken, the instant, in milliseconds, and with what it was
 * proved) and what may come next. Their own, never anyone else's.
 */
final readonly class WorkerDay
{
    /**
     * @param  list<array{type: string, time: string, at: int, evidence: array{qr: bool, zone: bool, key: bool}}>  $marks
     * @param  list<string>  $next
     * @param  array{start: string|null, minutes: int, lunchMinutes: int|null, lunchCountedMinutes: int|null, lunchRule: string|null}|null  $schedule
     */
    public function __construct(
        public string $center,
        public array $marks,
        public array $next,
        public string $timezone,
        public ?array $schedule,
    ) {}
}
