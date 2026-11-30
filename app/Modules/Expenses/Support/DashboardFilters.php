<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use Carbon\CarbonImmutable;
use Illuminate\Support\Str;

/**
 * What narrows the dashboard of Gastos and its CSV: a period of days (the current month by default, in the display time
 * zone), and a work center, an area, a person, a category and a project. Read leniently: a day that is not one, a period
 * backwards or an id that is not a uuid is no filter, never an error. Whether an id is of the company is checked by
 * DashboardPages.
 */
final readonly class DashboardFilters
{
    public function __construct(
        public CarbonImmutable $from,
        public CarbonImmutable $to,
        public ?string $centerId = null,
        public ?string $areaId = null,
        public ?string $personId = null,
        public ?string $categoryId = null,
        public ?string $projectId = null,
    ) {}

    /**
     * @param  array<array-key, mixed>  $query
     */
    public static function read(array $query): self
    {
        $timezone = config()->string('app.display_timezone');
        $from = self::day($query['from'] ?? null, $timezone);
        $to = self::day($query['to'] ?? null, $timezone);

        if ($from === null || $to === null || $from->greaterThan($to)) {
            $from = CarbonImmutable::now($timezone)->startOfMonth();
            $to = $from->endOfMonth()->startOfDay();
        }

        return new self($from, $to, self::id($query['center'] ?? null), self::id($query['area'] ?? null), self::id($query['person'] ?? null), self::id($query['category'] ?? null), self::id($query['project'] ?? null));
    }

    /** The same filters without the ones the company does not have. */
    public function keeping(?string $centerId, ?string $areaId, ?string $personId, ?string $categoryId, ?string $projectId): self
    {
        return new self($this->from, $this->to, $centerId, $areaId, $personId, $categoryId, $projectId);
    }

    /** The same filters over another period. */
    public function spanning(CarbonImmutable $from, CarbonImmutable $to): self
    {
        return new self($from, $to, $this->centerId, $this->areaId, $this->personId, $this->categoryId, $this->projectId);
    }

    private static function day(mixed $value, string $timezone): ?CarbonImmutable
    {
        if (! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1) {
            return null;
        }

        $day = CarbonImmutable::createFromFormat('!Y-m-d', $value, $timezone);

        // 30 February rolls over to March: it is not a day.
        return $day instanceof CarbonImmutable && $day->format('Y-m-d') === $value ? $day : null;
    }

    private static function id(mixed $value): ?string
    {
        return is_string($value) && Str::isUuid($value) ? $value : null;
    }
}
