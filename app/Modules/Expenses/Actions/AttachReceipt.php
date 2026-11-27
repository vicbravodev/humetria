<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Modules\Expenses\Enums\LineStatus;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PolicyResolver;
use App\Modules\Expenses\Support\PolicyTerms;
use App\Modules\Expenses\Support\ReceiptFiles;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Throwable;

/**
 * The receipt of what was spent (diseño §5.3). Without an invoice, a photo or a PDF is required and the line is not
 * deductible; above the no-invoice cap of the person's policy it is marked, never refused. The files arrive as the paths
 * of the uploads the request already received (Actions never touch HTTP), and nothing stays on the disk when the line is
 * not saved.
 */
final readonly class AttachReceipt
{
    public function __construct(private ReceiptFiles $files, private PolicyResolver $policies) {}

    /**
     * @throws RequestRefused receipt_missing, receipt_unreadable, receipt_too_large or invoice_not_ready
     */
    public function handle(string $lineId, ?string $xml, ?string $pdf, ?string $photo): ExpenseLine
    {
        $line = ExpenseLine::query()->findOrFail($lineId);

        // The invoice (XML + PDF) is read and checked by its own step.
        if ($xml !== null) {
            throw new RequestRefused('invoice_not_ready');
        }

        if ($pdf === null && $photo === null) {
            throw new RequestRefused('receipt_missing');
        }

        $stored = [];

        try {
            // Stored inside the transaction: a rollback gives the quota back, and the files are deleted after it.
            return DB::transaction(function () use ($line, $pdf, $photo, &$stored): ExpenseLine {
                $pdfPath = $pdf === null ? null : $stored[] = $this->files->keepPdf($pdf, $line->tenant_id);
                $photoPath = $photo === null ? null : $stored[] = $this->files->keepPhoto($photo, $line->tenant_id);
                $employeeId = ExpenseRequest::query()->findOrFail($line->request_id)->employee_id;
                $cap = ($this->policies->for([$employeeId])[$employeeId] ?? new PolicyTerms)->noInvoiceCap();

                $line->forceFill([
                    'pdf_path' => $pdfPath,
                    'photo_path' => $photoPath,
                    'deductible' => false,
                    'status' => LineStatus::Pending,
                    'exceeds_policy' => $line->exceeds_policy || ($cap !== null && $line->amount_cents > $cap),
                ])->save();

                Log::info('expenses.receipt_attached', ['line_id' => $line->id, 'request_id' => $line->request_id, 'files' => count($stored), 'exceeds_policy' => $line->exceeds_policy]);

                return $line;
            });
        } catch (Throwable $failure) {
            $this->files->delete(...$stored);

            throw $failure;
        }
    }
}
