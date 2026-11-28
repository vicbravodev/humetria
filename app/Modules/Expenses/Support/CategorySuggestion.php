<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Models\ExpenseCategory;

/**
 * The category of the company an invoice is of (C-18): that of its concept of the largest Importe among those whose key a
 * category in use knows (between two of the same Importe, the first in the invoice). For that concept the longest SAT
 * prefix wins (a hotel `901118` over travel `9011`); between two of the same length, the first by name.
 */
final class CategorySuggestion
{
    public static function for(CfdiFacts $invoice): ?string
    {
        $categories = ExpenseCategory::query()->whereNull('archived_at')->orderBy('name')->orderBy('id')->get(['id', 'sat_prefixes']);
        $best = null;
        $largest = -1;

        foreach ($invoice->concepts as $concept) {
            $category = self::forKey($categories, $concept['key']);

            if ($category !== null && $concept['amount'] > $largest) {
                [$best, $largest] = [$category, $concept['amount']];
            }
        }

        return $best;
    }

    /** @param  iterable<ExpenseCategory>  $categories */
    private static function forKey(iterable $categories, string $key): ?string
    {
        $best = null;
        $longest = 0;

        foreach ($categories as $category) {
            foreach ($category->sat_prefixes as $prefix) {
                if (strlen($prefix) > $longest && str_starts_with($key, $prefix)) {
                    [$best, $longest] = [$category->id, strlen($prefix)];
                }
            }
        }

        return $best;
    }
}
