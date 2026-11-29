<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * Where a vacancy is done, as its public page and Google read it: the work center's name and town (Tenancy), and what the
 * company chose to tell candidates about it on its careers page (its public address, how to get there, a photo).
 */
final readonly class VacancyPlace
{
    public function __construct(
        public string $name,
        public string $municipality,
        public string $state,
        public string $postalCode,
        public ?string $publicAddress,
        public ?string $howToGetThere,
        public ?string $photoPath,
    ) {}
}
