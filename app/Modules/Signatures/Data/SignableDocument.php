<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/**
 * A document a module hands over to be signed, already put together: its kind carries the module's prefix
 * (`disclosure.policy`), the text is what the person reads and what the acta freezes, and the answer the person chose (and
 * the source validated) is already written into that text, so the manifest's hash covers it.
 */
final readonly class SignableDocument
{
    /**
     * @param  array<string, scalar>  $answer
     */
    public function __construct(
        public string $kind,
        public string $reference,
        public string $title,
        public string $text,
        public ?string $fileSha256,
        public bool $withStroke,
        public bool $onTablet,
        public ?string $unsignedUrl,
        public string $returnUrl,
        public array $answer = [],
    ) {}

    /** The module the document belongs to: what comes before the dot of its kind. */
    public function module(): string
    {
        return explode('.', $this->kind, 2)[0];
    }
}
