<?php

declare(strict_types=1);

namespace App\Modules\WorkerAccess\Data;

use Carbon\CarbonImmutable;
use Carbon\CarbonInterface;

/**
 * A notice to one person about their portal: the WhatsApp template, its words in the order of its text (a company's name, a date,
 * a count; never anything about the person), the page its button opens, and what the module mails if the WhatsApp fails
 * (`$subjectId`: the request, the week, the person… whatever the module's own sending is about).
 */
final readonly class PortalNotice
{
    /** @param  list<string>  $parameters */
    public function __construct(
        public string $template,
        public string $employeeId,
        public string $routeName,
        public array $parameters,
        public string $subjectId,
    ) {}

    /**
     * How long a notice queued by a nightly task waits: until 8 in the morning in `$timezone` if it is earlier than that, otherwise
     * not at all (null). Nobody gets a WhatsApp at midnight.
     */
    public static function morning(string $timezone): ?CarbonImmutable
    {
        $now = CarbonImmutable::now($timezone);
        $eight = $now->setTime(8, 0);

        return $now->lessThan($eight) ? $eight : null;
    }

    /** A day as the notices say it: «lunes 16 de noviembre». */
    public static function day(CarbonInterface $date): string
    {
        return $date->isoFormat('dddd D [de] MMMM');
    }
}
