<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Results;

use App\Modules\Surveys\Enums\QuestionType;

/**
 * What one question says. Hidden: every figure is null, the base too, so a hidden group never tells how many it had.
 * Percentages are whole numbers out of the base (the people who answered the question).
 */
final readonly class QuestionResult
{
    /**
     * @param  list<array{label: string, count: int, pct: int}>|null  $options  choices, yes/no, the 1–5 of a scale and the 0–10 of a recommendation
     * @param  int|null  $favorable  scale and matrix: the share that answered 4 or 5
     * @param  list<array{row: string, distribution: list<int>, favorable: int}>|null  $matrix
     * @param  array{score: int, promoters: int, passives: int, detractors: int}|null  $recommend
     * @param  int|null  $textCount  open texts: how many there are (the texts are read apart)
     * @param  array<string, self>|null  $groups  under a cut: the groups that may be shown, by the value of the attribute
     * @param  bool  $hasHiddenGroups  under a cut: whether any group was left out (never how many)
     * @param  list<string>  $hiddenGroups  under a cut: the groups left out that may be named (never what they hold); the answers with no group are never among them
     */
    public function __construct(
        public string $key,
        public QuestionType $type,
        public string $title,
        public bool $wordingChanged,
        public bool $hidden,
        public ?int $base,
        public ?array $options = null,
        public ?int $favorable = null,
        public ?array $matrix = null,
        public ?array $recommend = null,
        public ?int $textCount = null,
        public ?array $groups = null,
        public bool $hasHiddenGroups = false,
        public array $hiddenGroups = [],
    ) {}

    /**
     * @param  array<string, self>  $groups
     * @param  list<string>  $named  the hidden groups that may be named
     */
    public function withGroups(array $groups, bool $hasHidden, array $named = []): self
    {
        return new self($this->key, $this->type, $this->title, $this->wordingChanged, $this->hidden, $this->base, $this->options, $this->favorable, $this->matrix, $this->recommend, $this->textCount, $groups, $hasHidden, $named);
    }
}
