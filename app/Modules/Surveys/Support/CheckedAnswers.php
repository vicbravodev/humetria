<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support;

/**
 * The answers of one response once AnswerSheet has checked them, by question key: the values (choices, numbers,
 * dates; «Otra» as AnswerSheet::OTHER) apart from what the person wrote, so an anonymous survey can keep its texts
 * where nothing ties them to the rest of the response.
 */
final readonly class CheckedAnswers
{
    /**
     * @param  array<string, string|int|float|list<string>|list<int>>  $values
     * @param  array<string, string>  $texts
     */
    public function __construct(public array $values, public array $texts) {}
}
