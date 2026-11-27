<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseCategory;

/**
 * The category of the company an invoice is of (diseño §5.3): the one in use whose SAT prefix starts a ClaveProdServ of it,
 * the longest prefix winning (a hotel `901118` over travel `9011`); between two of the same length, the first by name.
 */
final class CategorySuggestion
{
    /**
     * @param  list<string>  $productKeys
     */
    public static function for(array $productKeys): ?string
    {
        $best = null;
        $longest = 0;
        $categories = ExpenseCategory::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'sat_prefixes']);

        foreach ($categories as $category) {
            foreach ($category->sat_prefixes as $prefix) {
                if (strlen($prefix) > $longest && array_any($productKeys, fn (string $key): bool => str_starts_with($key, $prefix))) {
                    [$best, $longest] = [$category->id, strlen($prefix)];
                }
            }
        }

        return $best;
    }
}
