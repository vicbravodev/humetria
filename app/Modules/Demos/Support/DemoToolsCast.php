<?php

declare(strict_types=1);

namespace App\Modules\Demos\Support;

use App\Modules\Demos\Enums\Tool;
use Illuminate\Contracts\Database\Eloquent\CastsAttributes;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;

/**
 * The tools a demo request asks for. A stored value this version does not know is kept as it is: the nightly rollback
 * returns to a version whose database may already hold the tools of the next one, and the console must still open.
 *
 * @implements CastsAttributes<Collection<int, Tool|string>, iterable<Tool|string>>
 */
final class DemoToolsCast implements CastsAttributes
{
    /**
     * @param  array<string, mixed>  $attributes
     * @return Collection<int, Tool|string>
     */
    public function get(Model $model, string $key, mixed $value, array $attributes): Collection
    {
        $stored = is_string($value) ? json_decode($value, true) : null;
        $tools = [];

        foreach (is_array($stored) ? $stored : [] as $tool) {
            if (is_string($tool)) {
                $tools[] = Tool::tryFrom($tool) ?? $tool;
            }
        }

        return new Collection($tools);
    }

    /** @param  array<string, mixed>  $attributes */
    public function set(Model $model, string $key, mixed $value, array $attributes): string
    {
        $tools = [];

        foreach ($value ?? [] as $tool) {
            $tools[] = $tool instanceof Tool ? $tool->value : $tool;
        }

        return json_encode($tools, JSON_THROW_ON_ERROR);
    }
}
