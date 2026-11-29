<?php

declare(strict_types=1);

namespace App\Modules\Recruitment\Support;

/** Without a service account nothing is told: Google learns of a closed vacancy (410) on its next crawl. */
final class NullJobIndex implements JobIndex
{
    public function published(string $url): void {}

    public function removed(string $url): void {}
}
