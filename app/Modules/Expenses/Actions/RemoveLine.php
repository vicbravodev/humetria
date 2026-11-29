<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Enums\RequestKind;
use App\Modules\Expenses\Enums\RequestStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ProofClosing;
use App\Modules\Expenses\Support\ReceiptFiles;
use App\Modules\Expenses\Support\RequestLock;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * The person takes out what was spent (diseño §5.4): a line of their advance still being proven, or one accounting rejected,
 * with its files. A reimbursement asks for that much less. Taking out the last rejected one may close the review
 * (ProofClosing); the last line of a request in review is never taken out: cancelling it is the way.
 */
final readonly class RemoveLine
{
    public function __construct(private ReceiptFiles $files, private ProofClosing $closing) {}

    /**
     * @throws ModelNotFoundException<ExpenseLine|ExpenseRequest> when the line is not of a request of this person
     * @throws RequestRefused line_closed or last_line
     */
    public function handle(string $lineId, string $employeeId): void
    {
        $requestId = ExpenseLine::query()->findOrFail($lineId, ['request_id'])->request_id;
        ExpenseRequest::query()->where('employee_id', $employeeId)->findOrFail($requestId, ['id']);

        $line = DB::transaction(function () use ($lineId, $requestId): ExpenseLine {
            RequestLock::of($requestId);
            $request = ExpenseRequest::query()->lockForUpdate()->findOrFail($requestId);
            $line = ExpenseLine::query()->findOrFail($lineId);
            $proving = $request->kind === RequestKind::Advance && $request->status === RequestStatus::Released;
            $rejected = $request->status === RequestStatus::InReview && $line->status === LineStatus::Rejected;

            if ($line->phase !== LinePhase::Actual || (! $proving && ! $rejected)) {
                throw new RequestRefused('line_closed');
            }

            if ($rejected && ExpenseLine::query()->where('request_id', $requestId)->where('phase', LinePhase::Actual)->count() === 1) {
                throw new RequestRefused('last_line');
            }

            $line->delete();

            if ($request->kind === RequestKind::Reimbursement) {
                $request->update(['amount_cents' => $request->amount_cents - $line->amount_cents]);
            }

            $this->closing->closeIfDone($request);

            return $line;
        });

        $this->files->discard(...array_values(array_filter([$line->xml_path, $line->pdf_path, $line->photo_path])));
        Log::info('expenses.line_removed', ['line_id' => $line->id, 'request_id' => $line->request_id]);
    }
}
