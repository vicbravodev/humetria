<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/**
 * The sections of the careers page that one save changes, each whole: a list arrives with every item it keeps. A null
 * section is left as it was. A testimonial says only whether its person gave consent; the date is the server's.
 */
final readonly class CareersPageChanges
{
    /**
     * @param  array{headline?: string|null, pitch?: string|null}|null  $proposal  Only the parts the request sent.
     * @param  list<array{value: string, label: string}>|null  $facts
     * @param  list<array{icon: string, title: string, text: string}>|null  $values
     * @param  list<string>|null  $benefits
     * @param  list<array{title: string, text: string|null, time: string}>|null  $steps
     * @param  list<array{id: string|null, text: string, name: string, role: string, tenure: string|null, consent: bool}>|null  $testimonials
     */
    public function __construct(
        public ?array $proposal = null,
        public ?array $facts = null,
        public ?array $values = null,
        public ?array $benefits = null,
        public ?array $steps = null,
        public ?array $testimonials = null,
    ) {}
}
