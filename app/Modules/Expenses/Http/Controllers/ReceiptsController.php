<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\ReceiptFiles;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The receipts of a line, downloaded: from the panel by whoever views expenses, audited. A receipt of another request, of
 * another company, or of a kind the line does not have is a 404 that says nothing more.
 */
final class ReceiptsController extends Controller
{
    public function panel(mixed $tenant, string $expenseRequest, string $line, string $kind, ReceiptFiles $files, RecordAudit $audit): StreamedResponse
    {
        Gate::authorize('view-expenses');
        $request = ExpenseRequest::query()->findOrFail($expenseRequest, ['id']);
        $found = ExpenseLine::query()->where('request_id', $request->id)->findOrFail($line);
        $response = self::serve($found, $kind, $files);
        $audit->handle('expenses.receipt_viewed', $request, ['line_id' => $found->id, 'kind' => $kind]);

        return $response;
    }

    private static function serve(ExpenseLine $line, string $kind, ReceiptFiles $files): StreamedResponse
    {
        $path = match ($kind) {
            'xml' => $line->xml_path,
            'pdf' => $line->pdf_path,
            'photo' => $line->photo_path,
            default => null,
        };

        return $files->stream($path ?? abort(404), 'comprobante-'.substr($line->id, 0, 8));
    }
}
