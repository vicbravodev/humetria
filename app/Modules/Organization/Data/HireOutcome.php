<?php

declare(strict_types=1);

namespace App\Modules\Organization\Data;

/**
 * What came of a hire: `hired`, `rehired`, `no_seats` or `email_taken`, and the person's id (null with `no_seats`). A hire
 * that names whom it rehires may also come back `already_employed` (that person works here, with their id) or
 * `unknown_employee` (no such person in the company, null).
 */
final readonly class HireOutcome
{
    public function __construct(
        public string $status,
        public ?string $employeeId,
    ) {}
}
