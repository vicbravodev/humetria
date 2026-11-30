<?php

declare(strict_types=1);

namespace App\Modules\Surveys\Support\Definition;

use RuntimeException;

/** A version's definition that does not hold, with one message (es-MX) per field path (`sections.0.questions.2.options`). */
final class DefinitionError extends RuntimeException
{
    /** @param  array<string, string>  $errors */
    public function __construct(private readonly array $errors)
    {
        parent::__construct('The survey definition is invalid.');
    }

    /** @return array<string, string> */
    public function errors(): array
    {
        return $this->errors;
    }
}
