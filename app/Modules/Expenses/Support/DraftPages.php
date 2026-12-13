<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Support\Mxn;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * What a person keeps to ask for later («Por enviar», plan §6), as their app and their portal show it: only theirs, never
 * where its files are. An expense says what its receipt is (the XML of an invoice, a PDF, a photo, or none yet: «Falta
 * comprobante») and, with an invoice, who issued it and its total.
 */
final class DraftPages
{
    /**
     * The person's expenses kept to ask for later, newest first, with their total and how many still wait for a receipt.
     *
     * @return array{data: list<array<string, mixed>>, total: string, missingReceipts: int}
     */
    public static function pendingOf(string $employeeId): array
    {
        $drafts = ExpenseDraft::query()->where('employee_id', $employeeId)
            ->orderByDesc('spent_on')->orderByDesc('created_at')->orderByDesc('id')
            ->get();
        $names = self::categoryNames($drafts->pluck('category_id')->unique()->values()->all());

        return [
            'data' => array_values($drafts->map(fn (ExpenseDraft $draft): array => self::shown($draft, $names[$draft->category_id] ?? ''))->all()),
            'total' => Mxn::plain($drafts->sum(fn (ExpenseDraft $draft): int => $draft->amount_cents)),
            'missingReceipts' => $drafts->filter(fn (ExpenseDraft $draft): bool => self::receiptOf($draft) === null)->count(),
        ];
    }

    /**
     * Of what the person keeps, what still waits for its receipt («Falta comprobante»): how many, their total, and the first
     * as the list orders it (its category and amount), for «Pendientes» in the app (plan §8b).
     *
     * @return array{count: int, total: string, first: array{category: string, amount: string}|null}
     */
    public static function missingOf(string $employeeId): array
    {
        $drafts = ExpenseDraft::query()->where('employee_id', $employeeId)->whereNull('xml_path')->whereNull('pdf_path')->whereNull('photo_path')
            ->orderByDesc('spent_on')->orderByDesc('created_at')->orderByDesc('id')
            ->get(['id', 'category_id', 'amount_cents']);
        $first = $drafts->first();

        return [
            'count' => $drafts->count(),
            'total' => Mxn::plain($drafts->sum(fn (ExpenseDraft $draft): int => $draft->amount_cents)),
            'first' => $first === null ? null : ['category' => self::categoryNames([$first->category_id])[$first->category_id] ?? '', 'amount' => Mxn::plain($first->amount_cents)],
        ];
    }

    /**
     * One expense kept to ask for later, as the list shows it.
     *
     * @return array<string, mixed>
     */
    public static function of(ExpenseDraft $draft): array
    {
        return self::shown($draft, self::categoryNames([$draft->category_id])[$draft->category_id] ?? '');
    }

    /**
     * The photo or the PDF of an expense the person keeps, by `$kind`. Never its XML: the page shows who issued the invoice
     * and its total. A kind it does not have, or an expense of anybody else, is a 404 that says nothing more.
     */
    public static function file(ReceiptFiles $files, string $employeeId, string $draftId, mixed $kind): StreamedResponse
    {
        $draft = ExpenseDraft::query()->where('employee_id', $employeeId)->findOrFail($draftId);
        $path = match ($kind) {
            'pdf' => $draft->pdf_path,
            'photo' => $draft->photo_path,
            default => null,
        };

        return $files->stream($path ?? abort(404), 'comprobante-'.substr($draft->id, 0, 8));
    }

    /** What its receipt is: the XML of its invoice over its PDF over its photo; none yet is null («Falta comprobante»). */
    public static function receiptOf(ExpenseDraft $draft): ?string
    {
        return match (true) {
            $draft->xml_path !== null => 'xml',
            $draft->pdf_path !== null => 'pdf',
            $draft->photo_path !== null => 'photo',
            default => null,
        };
    }

    /** @return array<string, mixed> */
    private static function shown(ExpenseDraft $draft, string $category): array
    {
        return [
            'id' => $draft->id,
            'category' => $category,
            'categoryId' => $draft->category_id,
            'amount' => Mxn::plain($draft->amount_cents),
            'spentOn' => $draft->spent_on->toDateString(),
            'description' => $draft->description,
            'exceedsPolicy' => $draft->exceeds_policy,
            'overrunReason' => $draft->overrun_reason,
            'receipt' => self::receiptOf($draft),
            'invoice' => $draft->cfdi_total_cents === null ? null : ['issuer' => $draft->issuer_name ?? $draft->issuer_rfc, 'total' => Mxn::plain($draft->cfdi_total_cents)],
        ];
    }

    /**
     * The name of each category, archived too: an expense keeps the one it was kept with.
     *
     * @param  array<mixed>  $ids
     * @return array<string, string>
     */
    private static function categoryNames(array $ids): array
    {
        return ExpenseCategory::query()->whereKey($ids)->get(['id', 'name'])
            ->mapWithKeys(fn (ExpenseCategory $category): array => [$category->id => $category->name])
            ->all();
    }
}
