<?php

declare(strict_types=1);

namespace App\Modules\Onboarding\Support;

use Carbon\CarbonImmutable;

/**
 * A contract of art. 25 LFT as it reads today: its title, who celebrates it, its ten fractions (each with its text, or what
 * it is missing) and where it is signed. Every word is written here, so the sheet RH prints and the text the person reads in
 * their portal are the same, and its SHA-256 says exactly which one the person acknowledged.
 */
final readonly class ContractDraft
{
    /**
     * @param  list<array{number: string, title: string, body: string|null, missing: string|null, byPerson: bool}>  $fractions
     */
    public function __construct(
        public string $title,
        public string $intro,
        public string $closing,
        public string $employer,
        public ?string $center,
        public string $worker,
        public array $fractions,
        /** The kind of contract as fraction II names it («Por tiempo indeterminado»); null while it has none. */
        public ?string $kind = null,
    ) {}

    /**
     * The text as a page shows it, the same for RH's sheet and the person's portal.
     *
     * @return array<string, mixed>
     */
    public function text(): array
    {
        return ['title' => $this->title, 'intro' => $this->intro, 'closing' => $this->closing, 'employer' => $this->employer, 'center' => $this->center, 'fractions' => $this->clauses()];
    }

    /**
     * Where the person's acknowledgement stands for the contract as it reads today: `pending`, `signed`, or `outdated` (they
     * acknowledged one that changed since), with the day of the last one in the company's clock.
     *
     * @return array{state: 'pending'|'signed'|'outdated', on: string|null}
     */
    public function acknowledgement(?string $signed, ?CarbonImmutable $at): array
    {
        return [
            'state' => match (true) {
                $signed === null => 'pending',
                $this->printable() && hash_equals($this->sha256(), $signed) => 'signed',
                default => 'outdated',
            },
            'on' => $at?->setTimezone(config()->string('app.display_timezone'))->toDateString(),
        ];
    }

    public function printable(): bool
    {
        return $this->missing() === null;
    }

    /**
     * The first fraction that is missing something, what it misses and whether the person captures it in «Mi ingreso».
     *
     * @return array{number: string, text: string, byPerson: bool}|null
     */
    public function missing(): ?array
    {
        foreach ($this->fractions as $fraction) {
            if ($fraction['missing'] !== null) {
                return ['number' => $fraction['number'], 'text' => $fraction['missing'], 'byPerson' => $fraction['byPerson']];
            }
        }

        return null;
    }

    /** The SHA-256 of what the contract says (not the day it is printed). */
    public function sha256(): string
    {
        $clauses = array_map(fn (array $fraction): array => [$fraction['number'], $fraction['title'], $fraction['body']], $this->fractions);

        return hash('sha256', json_encode([$this->title, $this->intro, $clauses, $this->closing], JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR));
    }

    /**
     * The fractions as a page shows them.
     *
     * @return list<array{number: string, title: string, body: string|null, missing: string|null}>
     */
    public function clauses(): array
    {
        return array_map(fn (array $fraction): array => ['number' => $fraction['number'], 'title' => $fraction['title'], 'body' => $fraction['body'], 'missing' => $fraction['missing']], $this->fractions);
    }
}
