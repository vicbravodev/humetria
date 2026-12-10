<?php

declare(strict_types=1);

namespace App\Modules\Notifications\Support;

/** What Apple's or Google's push service answered: its status, its JSON body (empty when it had none) and its `Retry-After`. */
final readonly class PushAnswer
{
    /**
     * @param  array<array-key, mixed>  $body
     */
    public function __construct(public int $status, public array $body, public string $retryAfter) {}

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    /** A text field of the body, by its path (`error.status`); null when it is not text. */
    public function text(string $path): ?string
    {
        $value = data_get($this->body, $path);

        return is_string($value) ? $value : null;
    }
}
