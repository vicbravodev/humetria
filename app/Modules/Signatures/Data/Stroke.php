<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/**
 * The drawn signature: only coordinates, in integers inside a box of 1000 × 400, never pressure, speed or time (which
 * would be biometric data). From 1 to 40 lines, each of 2 to 500 points, 4 000 points at most in all.
 */
final readonly class Stroke
{
    public const int WIDTH = 1000;

    public const int HEIGHT = 400;

    public const int MAX_LINES = 40;

    public const int MAX_POINTS_PER_LINE = 500;

    public const int MAX_POINTS = 4000;

    /**
     * @param  list<list<array{int, int}>>  $strokes
     */
    private function __construct(private array $strokes) {}

    /**
     * The stroke the input describes, or null for anything else (another shape, a key too many, a point out of the box). The
     * keys may come in any order, as Postgres gives a jsonb back; the stroke always comes out in the canonical one.
     */
    public static function fromInput(mixed $input): ?self
    {
        if (! is_array($input) || count($input) !== 3 || ($input['w'] ?? null) !== self::WIDTH || ($input['h'] ?? null) !== self::HEIGHT) {
            return null;
        }
        $lines = $input['strokes'] ?? null;
        if (! is_array($lines) || ! array_is_list($lines) || $lines === [] || count($lines) > self::MAX_LINES) {
            return null;
        }

        $strokes = [];
        $total = 0;
        foreach ($lines as $line) {
            $points = self::line($line);
            if ($points === null) {
                return null;
            }
            $total += count($points);
            $strokes[] = $points;
        }

        return $total > self::MAX_POINTS ? null : new self($strokes);
    }

    /**
     * @return array{w: int, h: int, strokes: list<list<array{int, int}>>}
     */
    public function toArray(): array
    {
        return ['w' => self::WIDTH, 'h' => self::HEIGHT, 'strokes' => $this->strokes];
    }

    /** The SHA-256 (hex) of the stroke's JSON, the one the manifest carries. */
    public function sha256(): string
    {
        return hash('sha256', json_encode($this->toArray(), JSON_THROW_ON_ERROR));
    }

    /**
     * @return list<array{int, int}>|null
     */
    private static function line(mixed $line): ?array
    {
        if (! is_array($line) || ! array_is_list($line) || count($line) < 2 || count($line) > self::MAX_POINTS_PER_LINE) {
            return null;
        }

        $points = [];
        foreach ($line as $point) {
            if (! is_array($point) || array_keys($point) !== [0, 1]) {
                return null;
            }
            [$x, $y] = $point;
            if (! is_int($x) || ! is_int($y) || $x < 0 || $y < 0 || $x > self::WIDTH || $y > self::HEIGHT) {
                return null;
            }
            $points[] = [$x, $y];
        }

        return $points;
    }
}
