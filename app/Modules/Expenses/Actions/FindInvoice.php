<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Actions;

use App\Actions\RecordAudit;
use App\Modules\Expenses\Enums\LinePhase;
use App\Modules\Expenses\Models\ExpenseDraft;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Expenses\Models\ExpenseRequest;
use App\Modules\Expenses\Support\CfdiReader;
use App\Modules\Expenses\Support\PortalPages;
use App\Modules\Expenses\Support\ReceiptIntake;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\CurrentTenant;
use Illuminate\Support\Facades\Log;

/**
 * Accounting looks an invoice of the company up by its folio fiscal (C-08), to clear up one refused as someone else's: in
 * which request it is and which of its receipts («Partida N», as the review counts what was spent), in whose «Por enviar»
 * and since which day, or that nobody has it, by the rule that refuses it (ReceiptIntake). Never the amount, the issuer, the
 * RFC nor anything else of the expense. Each lookup goes to the audit trail and the logs with the last four characters of
 * the folio and what was found, never the whole folio nor whose it is (C-28).
 *
 * @phpstan-type Found array{found: 'request', requestId: string, name: string, kindLabel: string, statusLabel: string, line: int}|array{found: 'draft', name: string, since: string}|array{found: 'none'}
 */
final readonly class FindInvoice
{
    public function __construct(
        private ReceiptIntake $intake,
        private CurrentTenant $tenant,
        private Roster $roster,
        private RecordAudit $audit,
    ) {}

    /** The folio fiscal a typed folio is (without spaces, around it or inside, and in capitals), or null when it is none. */
    public static function uuidOf(string $folio): ?string
    {
        $uuid = strtoupper(preg_replace('/\s+/', '', $folio) ?? '');

        return preg_match(CfdiReader::UUID, $uuid) === 1 ? $uuid : null;
    }

    /**
     * Who of the company has the invoice of `$uuid` (as `uuidOf()` gives it).
     *
     * @return Found
     */
    public function handle(string $uuid): array
    {
        [$found, $subject] = match ($this->intake->invoiceHolder($this->tenant->id(), $uuid)) {
            'line' => $this->inRequest($uuid),
            'other' => [$this->inDraft($uuid), null],
            default => [['found' => 'none'], null],
        };
        $metadata = ['folio_ending' => substr($uuid, -4), 'found' => $found['found']];

        $this->audit->handle('expenses.invoice_looked_up', $subject, $metadata);
        Log::info('expenses.invoice_looked_up', $metadata);

        return $found;
    }

    /**
     * The request of the live line that has it, with who asked for it and the place of the line among what was spent.
     *
     * @return array{Found, ExpenseRequest|null}
     */
    private function inRequest(string $uuid): array
    {
        $line = ExpenseLine::query()->where('cfdi_uuid', $uuid)->whereNull('voided_at')->first();
        $request = $line === null ? null : ExpenseRequest::query()->find($line->request_id);

        if ($line === null || $request === null) {
            return [['found' => 'none'], null];
        }

        $spent = array_filter(PortalPages::linesOf([$request->id])[$request->id] ?? [], fn (array $row): bool => $row['phase'] === LinePhase::Actual->value);

        return [[
            'found' => 'request',
            'requestId' => $request->id,
            'name' => $this->roster->find($request->employee_id)->name ?? '',
            'kindLabel' => $request->kind->label(),
            'statusLabel' => $request->statusLabel(),
            'line' => array_flip(array_column(array_values($spent), 'id'))[$line->id] + 1,
        ], $request];
    }

    /**
     * Whose «Por enviar» has it, and since which day in Mexico City.
     *
     * @return array{found: 'draft', name: string, since: string}|array{found: 'none'}
     */
    private function inDraft(string $uuid): array
    {
        $draft = ExpenseDraft::query()->where('cfdi_uuid', $uuid)->first();

        return $draft === null ? ['found' => 'none'] : [
            'found' => 'draft',
            'name' => $this->roster->find($draft->employee_id)->name ?? '',
            'since' => $draft->created_at->setTimezone(config()->string('app.display_timezone'))->toDateString(),
        ];
    }
}
