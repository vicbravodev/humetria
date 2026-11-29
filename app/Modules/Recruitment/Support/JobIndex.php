<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

use Illuminate\Http\Client\RequestException;

/** Tells Google for Jobs that the page of a public vacancy appeared or changed, or that it is gone. */
interface JobIndex
{
    /** @throws RequestException when Google refuses it. */
    public function published(string $url): void;

    /** @throws RequestException when Google refuses it. */
    public function removed(string $url): void;
}
