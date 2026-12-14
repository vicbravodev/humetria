<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\LineDraft;
use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseCategory;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CategorySuggestion;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\RequestLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person adds what they really spent to their advance once its money was given (diseño §5.1): a category (left empty,
 * the one its invoice says), the amount, how it was paid (C-27), the day (never after today in Mexico City) and its receipt
 * (AttachReceipt), all saved together or not at all. The receipt may come later (decisión 1): the line waits for it, and the
 * proof is not sent without it (SubmitProof). Past the policy it is marked, never refused (LineTerms), and why it goes past
 * is asked once the proof is sent (P14, SubmitProof): what the phone kept without signal is never left out for lack of it.
 * The description never reaches the logs.
 */
final readonly class AddProofLine
{
    /** The most lines a proof takes: as many as a request, the detail is not paged. */
    public const int MOST_LINES = 20; // @pest-mutate-ignore: DecrementInteger,IncrementInteger

    public function __construct(private AttachReceipt $receipts, private PolicyResolver $policies) {}

    /**
     * `$id` is the one the phone gave it (§6b): a line already added under it to this advance is given back as it is, even
     * once the proof was sent, so what waited without signal is added once.
     *
     * @throws ModelNotFoundException<ExpenseRequest|ExpenseLine> when the advance is not of this person, or `$id` is of
     *                                                            something else, of any company
     * @throws RequestRefused category_missing, invoice_unreadable, spent_on_missing, spent_on_future, amount_not_positive, category_unavailable,
     *                        line_closed, too_many_lines, or what AttachReceipt refuses
     */
    public function handle(string $requestId, string $employeeId, LineDraft $draft, ?string $id = null): ExpenseLine
    {
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $today = CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString();
        $draft = $this->categorized($draft);

        $spentOn = $draft->spentOn ?? throw new RequestRefused('spent_on_missing');
        $refusal = match (true) { // @pest-mutate-ignore: TrueToFalse
            $spentOn->toDateString() > $today => 'spent_on_future',
            $draft->amountCents <= 0 => 'amount_not_positive',
            ! ExpenseCategory::query()->whereKey($draft->categoryId)->whereNull('archived_at')->exists() => 'category_unavailable',
            default => null,
        };

        if ($refusal !== null) {
            throw new RequestRefused($refusal);
        }

        $added = false;

        try {
            $line = DB::transaction(function () use ($requestId, $employeeId, $draft, $spentOn, $id, &$added): ExpenseLine {
                return $this->added($requestId, $employeeId, $draft, $spentOn, $id, $added);
            });
        } catch (UniqueConstraintViolationException $violation) {
            // Someone else took the id between its look-up and the save: it is theirs, never this person's.
            throw $id !== null && $violation->index === 'expense_lines_pkey' ? (new ModelNotFoundException)->setModel(ExpenseLine::class, [$id]) : $violation;
        }

        if ($added) {
            Log::info('expenses.proof_line_added', ['line_id' => $line->id, 'request_id' => $line->request_id, 'exceeds_policy' => $line->exceeds_policy]);
        }

        return $line;
    }

    /**
     * @param-out bool  $added  whether the line is new, not one already added under `$id`
     *
     * @throws RequestRefused line_closed, too_many_lines, or what AttachReceipt refuses
     */
    private function added(string $requestId, string $employeeId, LineDraft $draft, CarbonImmutable $spentOn, ?string $id, bool &$added): ExpenseLine
    {
        // Held until the end, and taken before the id is looked up: two uploads of one id never both add it.
        RequestLock::of($requestId);
        $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);
        $kept = $id === null ? null : $this->kept($id, $requestId);

        if ($kept !== null) {
            return $kept;
        }

        if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
            throw new RequestRefused('line_closed');
        }

        if (ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->count() >= self::MOST_LINES) {
            throw new RequestRefused('too_many_lines');
        }

        $terms = $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms;
        $description = trim($draft->description ?? '');
        // Without its receipt yet only the cap of its category is known. Why it goes past is kept only when written: it is
        // asked once the proof is sent (P14), never here.
        $flags = LineTerms::flags(
            $terms,
            new LineFacts($draft->categoryId, $draft->amountCents, $draft->hasReceipt(), $draft->xml !== null, $draft->paidWith),
            ExpenseLine::withoutInvoiceUpTo($requestId, $spentOn),
        );
        $overrun = $flags['exceeds'] ? $draft->writtenOverrunReason() : null;
        $added = true;
        $line = ExpenseLine::query()->forceCreate([
            'id' => $id,
            'tenant_id' => $request->tenant_id,
            'request_id' => $request->id,
            'phase' => LinePhase::Actual,
            'category_id' => $draft->categoryId,
            'amount_cents' => $draft->amountCents,
            'paid_with' => $draft->paidWith,
            'spent_on' => $spentOn->toDateString(),
            'description' => $description === '' ? null : $description,
            'overrun_reason' => $overrun,
            'exceeds_policy' => $flags['exceeds'],
        ]);

        // Without its receipt it waits for it: AttachReceipt gives it later, and the proof is not sent without it.
        return $draft->hasReceipt() ? $this->receipts->handle($line->id, $draft->xml, $draft->pdf, $draft->photo) : $line;
    }

    /** The line already added under `$id` to this advance; whatever else has it is someone else's, or not a line of it. */
    private function kept(string $id, string $requestId): ?ExpenseLine
    {
        // Ids are unique across companies, and an expense kept to ask for later becomes a line under its own: looked up in
        // all of them, so another company's is never taken for free.
        $line = ExpenseLine::query()->withoutGlobalScopes()->find($id);

        if ($line === null && ! ExpenseDraft::query()->withoutGlobalScopes()->whereKey($id)->exists()) {
            return null;
        }

        return $line?->request_id === $requestId ? $line : throw (new ModelNotFoundException)->setModel(ExpenseLine::class, [$id]);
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
