<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Http\Controllers;

use App\Actions\RecordAudit;
use App\Http\Controllers\Controller;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\PortalTeamPages;
use App\Modules\Expenses\Support\PortalVisitor;
use App\Modules\Expenses\Support\ReceiptFiles;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Gate;
use Symfony\Component\HttpFoundation\StreamedResponse;

/**
 * The receipts of a line, downloaded: from the panel by whoever views expenses, audited; from the portal by the person who
 * asked for it and by the manager who has it now. A receipt of another request, of another company, of a kind the line
 * does not have, or that is not the visitor's to see is a 404 that says nothing more.
 */
final class ReceiptsController extends Controller
{
    /** `?inline=1` shows a PDF or a photo inside the review (ReceiptFiles::stream), audited the same as a download. */
    public function panel(Request $http, mixed $tenant, string $expenseRequest, string $line, string $kind, ReceiptFiles $files, RecordAudit $audit): StreamedResponse
    {
        Gate::authorize('view-expenses');
        $request = ExpenseRequest::query()->findOrFail($expenseRequest, ['id']);
        $found = ExpenseLine::query()->where('request_id', $request->id)->findOrFail($line);
        $response = self::serve($found, $kind, $files, $http->boolean('inline'));
        $audit->handle('expenses.receipt_viewed', $request, ['line_id' => $found->id, 'kind' => $kind]);

        return $response;
    }

    /** The person, of their own request, whatever their center (as the page that shows it). */
    public function own(Request $http, string $tenant, string $request, string $line, PortalVisitor $visitor, ReceiptFiles $files): StreamedResponse
    {
        $found = ExpenseRequest::query()->where('employee_id', $visitor->current()->employeeId)->findOrFail($request, ['id']);

        return self::serve(ExpenseLine::query()->where('request_id', $found->id)->findOrFail($line), self::kindOf($http), $files);
    }

    /** The manager, of a request of their team while it waits for them: the same ones their page lists. */
    public function team(Request $http, string $tenant, string $request, string $line, PortalVisitor $visitor, ReceiptFiles $files): StreamedResponse
    {
        $found = PortalTeamPages::waitingFor($visitor->current()->employeeId)->findOrFail($request, ['id']);

        return self::serve(ExpenseLine::query()->where('request_id', $found->id)->findOrFail($line), self::kindOf($http), $files);
    }

    /** The kind asked in the query: anything but a plain word (a list, nothing) is no kind, and so a 404. */
    private static function kindOf(Request $http): string
    {
        $kind = $http->query('kind');

        return is_string($kind) ? $kind : '';
    }

    /** A file of the receipt of a line: the XML of its invoice, its PDF or its photo; a kind it does not have is a 404. */
    public static function serve(ExpenseLine $line, string $kind, ReceiptFiles $files, bool $inline = false): StreamedResponse
    {
        $path = match ($kind) {
            'xml' => $line->xml_path,
            'pdf' => $line->pdf_path,
            'photo' => $line->photo_path,
            default => null,
        };

        return $files->stream($path ?? abort(404), 'comprobante-'.substr($line->id, 0, 8), $inline);
    }
}
