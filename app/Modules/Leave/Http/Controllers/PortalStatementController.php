<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Http\Controllers\Controller;
use App\Modules\Leave\Actions\AcknowledgeStatement;
use App\Modules\Leave\Actions\RecordStatementPrint;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Support\PortalVisitor;
use App\Modules\Leave\Support\StatementSheet;
use App\Modules\Leave\Support\StatementSignableSource;
use App\Modules\WorkerAccess\Contracts\WorkerCredentials;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Http\RedirectResponse;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The annual statement of a period (LFT art. 81) in the pages of the person it is about, who confirms they received it:
 * signed with a stroke and their key (spec «Firma por documento» §7), or, without a key, a confirmation without a signature.
 * Somebody else's statement does not exist.
 */
final class PortalStatementController extends Controller
{
    public function show(string $tenant, string $statement, PortalVisitor $visitor, StatementSheet $sheet, WorkerCredentials $credentials): Response
    {
        $person = $visitor->current();
        $own = LeaveStatement::query()->where('employee_id', $person->employeeId)->findOrFail($statement);
        $acta = $sheet->acta($own);

        return Inertia::render('leave/portal-statement', [
            'slug' => $tenant,
            'company' => $person->companyName,
            'statement' => ['id' => $own->id],
            'sheet' => $sheet->for($own),
            'printUrl' => route('portal.vacations.statements.print', [$tenant, $own->id]),
            'hasKey' => ($credentials->countsByEmployee([$person->employeeId])[$person->employeeId] ?? null)?->active > 0,
            'signUrl' => $own->acknowledged_at !== null ? null : route('signatures.portal.show', ['tenant' => $tenant, 'kind' => StatementSignableSource::KIND, 'reference' => $own->id]),
            'acta' => $acta === null ? null : ['line' => $acta['line'], 'url' => route('signatures.portal.print', [$tenant, $acta['id']])],
        ]);
    }

    /** The person's printed statement: the record of the printing has no user, and gives the sheet its folio. */
    public function print(string $tenant, string $statement, PortalVisitor $visitor, StatementSheet $sheet, RecordStatementPrint $record, PrintedDocument $document): View
    {
        $own = LeaveStatement::query()->where('employee_id', $visitor->current()->employeeId)->findOrFail($statement);
        $data = $sheet->for($own);

        return view('leave.statement-print', ['statement' => $data, 'signedLine' => $sheet->acta($own)['line'] ?? null, 'sheet' => $document->sheet('VAC', $record->handle($own), $data['name'], null)]);
    }

    public function acknowledge(string $tenant, string $statement, PortalVisitor $visitor, AcknowledgeStatement $acknowledge): RedirectResponse
    {
        $acknowledge->handle($visitor->current()->employeeId, $statement);

        return to_route('portal.vacations.statements.show', [$tenant, $statement]);
    }
}
