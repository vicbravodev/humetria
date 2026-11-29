<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;

/**
 * A category of expense of the company (diseño §5.2): added, changed or taken out of use. Archived, never deleted, so the
 * lines that used it keep it; its name is free again for a new one.
 */
final readonly class SaveCategory
{
    public function __construct(private CurrentTenant $tenant) {}

    /**
     * @param  list<string>  $satPrefixes
     *
     * @throws ValidationException
     */
    public function handle(string $name, array $satPrefixes, ?string $categoryId = null): ExpenseCategory
    {
        $category = $categoryId === null ? new ExpenseCategory(['tenant_id' => $this->tenant->id()]) : ExpenseCategory::query()->findOrFail($categoryId);
        $name = trim($name);

        $error = match (true) { // @pest-mutate-ignore: TrueToFalse
            $category->archived_at !== null => 'Esta categoría está archivada: ya no se cambia.',
            ExpenseCategory::query()->whereNull('archived_at')->where('name', $name)->whereKeyNot($category->id)->exists() => 'Ya hay una categoría con ese nombre.',
            default => null,
        };

        if ($error !== null) {
            throw ValidationException::withMessages(['name' => $error]);
        }

        try {
            // Its own savepoint: a name taken in between fails only this insert, not the caller's transaction.
            DB::transaction(fn () => $category->fill(['name' => $name, 'sat_prefixes' => array_values(array_unique($satPrefixes))])->save());
        } catch (UniqueConstraintViolationException) {
            throw ValidationException::withMessages(['name' => 'Ya hay una categoría con ese nombre.']);
        }

        Log::info('expenses.category_saved', ['category_id' => $category->id]);

        return $category;
    }

    public function archive(string $categoryId): void
    {
        $category = ExpenseCategory::query()->findOrFail($categoryId);

        if ($category->archived_at === null) {
            $category->update(['archived_at' => now()]);
            Log::info('expenses.category_archived', ['category_id' => $category->id]);
        }
    }
}
