<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

/** Who signs from the app: the person, their name, and the key of their phone (the id a mark or an acceptance keeps). */
final readonly class WorkerAppSigner
{
    public function __construct(
        public string $employeeId,
        public string $personName,
        public string $credentialId,
    ) {}
}
