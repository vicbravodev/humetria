<?php

declare(strict_types=1);

namespace App\Modules\Leave\Http\Controllers;

use App\Modules\Leave\Actions\RecordStatementPrint;
use App\Modules\Leave\Models\LeaveStatement;
use App\Modules\Leave\Support\StatementSheet;
use App\Support\PrintedDocument;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Facades\Gate;
use Inertia\Inertia;
use Inertia\Response;

/**
 * The annual statement (LFT art. 81) of a person, on screen with whether they confirmed they received it (with the level and
 * folio of its acta when they signed it, spec «Firma por documento» §7), and as its printed sheet. Owner, hr and viewer read
 * it; one of another company or made up is a 404.
 */
final readonly class StatementController
{
    public function show(mixed $tenant, string $statement, StatementSheet $sheet): Response
    {
        Gate::authorize('view-vacations');
        $own = LeaveStatement::query()->findOrFail($statement);
        $acta = $sheet->acta($own);

        return Inertia::render('leave/statement', [
            'employeeId' => $own->employee_id,
            'sheet' => $sheet->for($own),
            'printUrl' => route('tenant.vacations.statements.print', [$tenant, $own->id]),
            'acta' => $acta === null ? null : ['line' => $acta['line'], 'url' => route('tenant.signatures.print', [$tenant, $acta['id']])],
            'ackLabel' => $own->acknowledged_at === null ? null : ($acta['label'] ?? 'Confirmación sin firma'),
        ]);
    }

    /** It names the person it is about, never who printed it: the record behind the folio says that. */
    public function print(mixed $tenant, string $statement, StatementSheet $sheet, RecordStatementPrint $record, PrintedDocument $document): View
    {
        Gate::authorize('view-vacations');
        $own = LeaveStatement::query()->findOrFail($statement);
        $data = $sheet->for($own);

        return view('leave.statement-print', ['statement' => $data, 'signedLine' => $sheet->acta($own)['line'] ?? null, 'sheet' => $document->sheet('VAC', $record->handle($own), $data['name'], null)]);
    }
}
