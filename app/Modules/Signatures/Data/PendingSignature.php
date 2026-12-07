<?php

declare(strict_types=1);

namespace App\Modules\Signatures\Data;

/** A signature begun: the id to complete it with and the options for `navigator.credentials.get()`. */
final readonly class PendingSignature
{
    /**
     * @param  array<mixed>  $options
     */
    public function __construct(public string $id, public array $options) {}
}
