<?php

declare(strict_types=1);

namespace App\Modules\Attendance\Support;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A week of the registro: Monday 00:00 to Sunday 23:59:59 in the zone of a work center (the design's Semana y día; the
 * design of time zones: a person's week is read in the zone of their center).
 */
final readonly class WeekPeriod
{
    private function __construct(private CarbonImmutable $start) {}

    public static function containing(CarbonImmutable $instant, string $timezone): self
    {
        return new self($instant->setTimezone($timezone)->startOfWeek(CarbonInterface::MONDAY));
    }

    /** The week of a local calendar date, whatever time zone its Carbon carries. */
    public static function ofDate(CarbonImmutable $date, string $timezone): self
    {
        return self::containing(CarbonImmutable::parse($date->toDateString(), $timezone), $timezone);
    }

    /**
     * The week a page asks for by any date in it (Y-m-d, local): the last one that ended when it asks none or not a real
     * date, and the one under way instead of one still to come.
     */
    public static function asked(string $day, string $timezone): self
    {
        $current = self::containing(CarbonImmutable::now(), $timezone);
        $date = preg_match('/^\d{4}-\d{2}-\d{2}$/', $day) === 1 ? CarbonImmutable::createFromFormat('!Y-m-d', $day, $timezone) : null;

        // createFromFormat rolls 2026-02-30 over to March: only a date that reads back the same is one.
        if (! $date instanceof CarbonImmutable || $date->format('Y-m-d') !== $day) {
            return self::ofDate($current->start()->subWeek(), $timezone);
        }

        $asked = self::ofDate($date, $timezone);

        return $asked->start()->greaterThan($current->start()) ? $current : $asked;
    }

    /** The IANA zone it is read in. */
    public function timezone(): string
    {
        return $this->start->getTimezone()->getName();
    }

    /** Whether its Sunday ended: only then can the person answer for it. */
    public function isOver(): bool
    {
        return CarbonImmutable::now()->greaterThanOrEqualTo($this->nextStartUtc());
    }

    public function start(): CarbonImmutable
    {
        return $this->start;
    }

    public function end(): CarbonImmutable
    {
        return $this->start->endOfWeek(CarbonInterface::SUNDAY);
    }

    /**
     * The first instant of the week in UTC. Queries bind these, never the local bounds: a Carbon binding loses its offset
     * and the database session is UTC.
     */
    public function startUtc(): CarbonImmutable
    {
        return $this->start->utc();
    }

    /** The first instant of the next week in UTC: an exclusive upper bound, so no microsecond is lost at the edge. */
    public function nextStartUtc(): CarbonImmutable
    {
        return $this->start->addWeek()->utc();
    }

    /** The local day an instant falls on, at its midnight. */
    public function localDate(CarbonImmutable $instant): CarbonImmutable
    {
        return $instant->setTimezone($this->timezone())->startOfDay();
    }
}
