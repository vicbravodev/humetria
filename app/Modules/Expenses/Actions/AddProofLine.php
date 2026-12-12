<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\PaidWith;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\RequestLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person adds what they really spent to their advance once its money was given (diseño §5.1): a category (left empty,
 * the one its invoice says), the amount, how it was paid (C-27), the day (never after today in Mexico City) and its receipt (AttachReceipt), all
 * saved together or not at all. Above the
 * cap of its category it is marked, never refused. The description never reaches the logs.
 */
final readonly class AddProofLine
{
    /** The most lines a proof takes: as many as a request, the detail is not paged. */
    public const int MOST_LINES = 20; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private AttachReceipt $receipts, private PolicyResolver $policies) {}

    /**
     * @throws ModelNotFoundException<ExpenseRequest> when the advance is not of this person
     * @throws RequestRefused category_missing, invoice_unreadable, receipt_missing, spent_on_missing, spent_on_future, amount_not_positive, category_unavailable,
     *                        line_closed, too_many_lines, overrun_reason_missing, or what AttachReceipt refuses
     */
    public function handle(string $requestId, string $employeeId, LineDraft $draft): ExpenseLine
    {
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();
        $draft = $this->categorized($draft);

        $refusal = match (true) { // @pest-mutate-ignore: TrueToFalse
            ! $draft->hasReceipt() => 'receipt_missing',
            $draft->spentOn === null => 'spent_on_missing',
            $draft->spentOn->toDateString() > $today => 'spent_on_future',
            $draft->amountCents <= 0 => 'amount_not_positive',
            ! ExpenseCategory::query()->whereKey($draft->categoryId)->whereNull('archived_at')->exists() => 'category_unavailable',
            default => null,
        };

        if ($refusal !== null) {
            throw new RequestRefused($refusal);
        }

        $line = DB::transaction(function () use ($requestId, $employeeId, $draft): ExpenseLine {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
                throw new RequestRefused('line_closed');
            }

            if (ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->count() >= self::MOST_LINES) {
                throw new RequestRefused('too_many_lines');
            }

            $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;
            $cap = $terms->capFor($draft->categoryId);
            $description = trim($draft->description ?? '');
            // Checked before its receipt is kept: past the policy, never without why (C-17). The company wallet has no invoice of
            // each load and is never held to the caps without one (C-27).
            $overrun = $terms->exceeds($draft->categoryId, $draft->amountCents, $draft->xml === null && $draft->paidWith !== PaidWith::CompanyWallet, ExpenseLine::withoutInvoiceUpTo($requestId, $draft->spentOn))
                ? $draft->overrunReasonOrRefuse()
                : null;
            $line = ExpenseLine::query()->create([
                'tenant_id' => $request->tenant_id,
                'request_id' => $request->id,
                'phase' => LinePhase::Actual,
                'category_id' => $draft->categoryId,
                'amount_cents' => $draft->amountCents,
                'paid_with' => $draft->paidWith,
                'spent_on' => $draft->spentOn->toDateString(),
                'description' => $description === '' ? null : $description,
                'overrun_reason' => $overrun,
                'exceeds_policy' => $cap !== null && $draft->amountCents > $cap,
            ]);

            return $this->receipts->handle($line->id, $draft->xml, $draft->pdf, $draft->photo);
        });

        Log::info('expenses.proof_line_added', ['line_id' => $line->id, 'request_id' => $line->request_id, 'exceeds_policy' => $line->exceeds_policy]);

        return $line;
    }

    /** A line left without its category takes the one its invoice says; without an invoice, the person chooses it. */
    private function categorized(LineDraft $draft): LineDraft
    {
        if ($draft->categoryId !== '') {
            return $draft;
        }

        try {
            $suggested = $draft->xml === null ? null : CategorySuggestion::for(CfdiReader::read(ReceiptFiles::bytesOf($draft->xml)));
        } catch (UnreadableCfdi $unreadable) {
            throw new RequestRefused('invoice_unreadable', previous: $unreadable);
        }

        return $draft->withCategory($suggested ?? throw new RequestRefused('category_missing'));
    }
}
