<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Data\LineFacts;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\DraftsRefused;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ExpenseNotifier;
use App\Modules\Expenses\Support\LineTerms;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\RequestLock;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person sends the proof of their advance (diseño §5.1): what they spent, each line with its receipt, goes to accounting
 * to be reviewed receipt by receipt. Without a line of what was spent there is nothing to send. Every line is read again by
 * the policy in force (LineTerms), what goes before it without invoice counted in the order spent_on, created_at, id: its
 * mark is kept, and one past the policy is never sent without why (C-17, P14). A line still without its receipt, or past the
 * policy without why, is refused by its id, all of them at once (DraftsRefused). The whys never reach the logs.
 */
final readonly class SubmitProof
{
    public function __construct(private ExpenseNotifier $notifier, private PolicyResolver $policies) {}

    /**
     * @param  array<string, string>  $overrunReasons  why each line goes past the policy, by its id, written now
     *
     * @throws ModelNotFoundException<ExpenseRequest> when the advance is not of this person
     * @throws RequestRefused line_closed (not a released advance) or no_lines
     * @throws DraftsRefused receipt_missing or overrun_reason_missing, by the id of each line
     */
    public function handle(string $requestId, string $employeeId, array $overrunReasons = []): ExpenseRequest
    {
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);
        $lines = 0;

        $request = DB::transaction(function () use ($requestId, $employeeId, $overrunReasons, &$lines): ExpenseRequest {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);

            if ($request->kind !== RequestKind::Advance || $request->status !== RequestStatus::Released) {
                throw new RequestRefused('line_closed');
            }

            $spent = ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)
                ->orderBy('spent_on')->orderBy('created_at')->orderBy('id')->get();
            $lines = $spent->count();

            if ($lines === 0) {
                throw new RequestRefused('no_lines');
            }

            $this->marked($spent, $this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms, $overrunReasons);
            // A new step of accounting: its business days count from today, and the owner may be told of it again.
            $request->update(['status' => RequestStatus::InReview, 'step_started_on' => CarbonImmutable::now(config()->string('app.display_timezone'))->toDateString(), 'owner_alerted_at' => null]);

            return $request;
        });

        Log::info('expenses.proof_submitted', ['request_id' => $request->id, 'employee_id' => $request->employee_id, 'lines' => $lines]);
        $this->notifier->moved($request);

        return $request;
    }

    /**
     * Each line marked by the policy in force, with why it goes past (the one written now over the one it had); every line
     * that cannot be sent is refused at once, and then none is changed.
     *
     * @param  Collection<int, ExpenseLine>  $spent  in the order spent_on, created_at, id
     * @param  array<string, string>  $overrunReasons
     *
     * @throws DraftsRefused receipt_missing or overrun_reason_missing, by the id of each line
     */
    private function marked(Collection $spent, PolicyTerms $terms, array $overrunReasons): void
    {
        $rest = 0;
        $marks = [];
        $refusals = [];

        foreach ($spent as $line) {
            $facts = new LineFacts($line->category_id, $line->amount_cents, $line->xml_path !== null || $line->pdf_path !== null || $line->photo_path !== null, $line->cfdi_uuid !== null, $line->paid_with);
            $flags = LineTerms::flags($terms, $facts, $rest);
            $rest += LineTerms::counted($facts);
            $why = self::written($overrunReasons[$line->id] ?? null) ?? $line->overrun_reason;
            $marks[] = [$line, $flags['exceeds'], $why];

            $refusal = match (true) { // @pest-mutate-ignore: TrueToFalse
                ! $facts->hasReceipt => 'receipt_missing',
                $flags['needsWhy'] && $why === null => 'overrun_reason_missing',
                default => null,
            };

            if ($refusal !== null) {
                $refusals[] = ['id' => $line->id, 'reason' => $refusal];
            }
        }

        if ($refusals !== []) {
            throw new DraftsRefused($refusals);
        }

        foreach ($marks as [$line, $exceeds, $why]) {
            $line->update(['exceeds_policy' => $exceeds, 'overrun_reason' => $exceeds ? $why : $line->overrun_reason]);
        }
    }

    /** What the person wrote, trimmed; null when blank. */
    private static function written(?string $reason): ?string
    {
        $reason = trim($reason ?? '');

        return $reason === '' ? null : $reason;
    }
}
