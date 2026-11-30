<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * What came of «Contratar»: `hired`, `rehired` (someone who had left came back) or `moved` (someone who works here took the
 * position), with the person's id; or `no_seats` and `email_taken`, and then nothing changed.
 */
final readonly class HireResult
{
    public const array DONE = ['hired', 'rehired', 'moved']; // @pest-mutate-ignore: RemoveArrayItem

    public function __construct(
        public string $status,
        public ?string $employeeId,
    ) {}

    public function done(): bool
    {
        return in_array($this->status, self::DONE, true);
    }
}
