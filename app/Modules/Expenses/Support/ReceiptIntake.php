<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;
use Illuminate\Support\Facades\DB;

/**
 * What a receipt is, apart from the line it proves (diseño §5.3): its invoice read and checked (to the company of the
 * person's work center), the fingerprint of a receipt without invoice, its files kept, and the invoice or the ticket never
 * held twice within the company, by a live line or by an expense a person keeps to ask for later (C-08; plan «Por enviar»,
 * P1). Whether someone holds it is checked inside the transaction that keeps it, with the lock of the receipt taken first
 * (ReceiptLock, §4), in one statement over both tables: one moment, so an expense sent between two queries is never seen
 * in neither. What the line asks of it (its amount) stays with whoever attaches it.
 */
final readonly class ReceiptIntake
{
    public function __construct(
        private ReceiptFiles $files,
        private Roster $roster,
        private WorkCenters $workCenters,
    ) {}

    /**
     * What the invoice (its bytes) says, once it is to the company; nothing is stored, and whether someone holds it is for
     * `claimInvoice()`.
     *
     * @throws RequestRefused invoice_unreadable (the UnreadableCfdi as its previous) or invoice_other_company
     */
    public function invoice(string $xml, string $employeeId): CfdiFacts
    {
        try {
            $invoice = CfdiReader::read($xml);
        } catch (UnreadableCfdi $unreadable) {
            throw new RequestRefused('invoice_unreadable', previous: $unreadable);
        }

        $company = $this->companyRfc($employeeId);

        // The company's RFC is kept as the SAT writes it (tenants_rfc_format), as the reader gives the receiver's.
        if ($company === null || $company !== $invoice->receiverRfc) {
            throw new RequestRefused('invoice_other_company');
        }

        return $invoice;
    }

    /**
     * The RFC an invoice of the person is to: the company of their work center now (C-07), as the SAT writes it; none
     * without a work center or an RFC.
     */
    public function companyRfc(string $employeeId): ?string
    {
        $workCenterId = $this->roster->find($employeeId)?->workCenterId;

        return $workCenterId === null ? null : $this->workCenters->profile($workCenterId)?->rfc;
    }

    /**
     * Takes the lock of the invoice of `$uuid` and refuses it when the company holds it anywhere but in the expenses of
     * `$spared` (the line's own invoice, sent again with the PDF it lacked, is still its own; a voided line holds none):
     * in a line, in an expense `$employeeId` keeps to ask for later, or in one someone else keeps, never saying whose (P2).
     * Meant inside the transaction that keeps it: the lock is held until it ends.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused invoice_used, invoice_pending or invoice_held
     */
    public function claimInvoice(string $tenantId, string $uuid, string $employeeId, array $spared): void
    {
        ReceiptLock::of($tenantId, $uuid);
        $this->checkInvoice($tenantId, $uuid, $employeeId, $spared);
    }

    /**
     * What `claimInvoice()` refuses, without its lock: for what only reads the invoice and keeps nothing, so a reading never
     * waits for whoever keeps one (what it says may change the next moment), and for whoever already holds the locks of
     * every receipt it moves.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused invoice_used, invoice_pending or invoice_held
     */
    public function checkInvoice(string $tenantId, string $uuid, string $employeeId, array $spared): void
    {
        $refusal = match ($this->holder('cfdi_uuid', $tenantId, $uuid, $employeeId, $spared)) {
            'line' => 'invoice_used',
            'own' => 'invoice_pending',
            'other' => 'invoice_held',
            default => null,
        };

        if ($refusal !== null) {
            throw new RequestRefused($refusal);
        }
    }

    /**
     * Who of the company holds the invoice of `$uuid`, by the rule `checkInvoice()` refuses with for someone who keeps none:
     * a live line ('line'), an expense someone keeps to ask for later ('other'), or nobody (null). For whoever looks it up.
     */
    public function invoiceHolder(string $tenantId, string $uuid): ?string
    {
        $holder = $this->holder('cfdi_uuid', $tenantId, $uuid, null, []);

        return is_string($holder) ? $holder : null;
    }

    /** The SHA-256 of a receipt without invoice as it came, the photo's over the PDF's; an invoice or no file has none. */
    public function fingerprint(?CfdiFacts $invoice, ?string $pdf, ?string $photo): ?string
    {
        $file = $photo ?? $pdf;

        return $invoice === null && $file !== null ? hash('sha256', ReceiptFiles::bytesOf($file)) : null;
    }

    /**
     * Keeps each file given (the invoice as its bytes), meant inside the transaction of the line: a rollback gives the
     * quota back. Each path is added to `$stored` as it is kept, for the caller to delete them all when anything fails.
     *
     * @param  list<string>  $stored
     *
     * @param-out list<string>  $stored
     *
     * @return array{xml: ?string, pdf: ?string, photo: ?string}
     */
    public function store(string $tenantId, ?string $xml, ?string $pdf, ?string $photo, array &$stored): array
    {
        return [
            'xml' => $xml === null ? null : $stored[] = $this->files->keepXml($xml, $tenantId),
            'pdf' => $pdf === null ? null : $stored[] = $this->files->keepPdf($pdf, $tenantId),
            'photo' => $photo === null ? null : $stored[] = $this->files->keepPhoto($photo, $tenantId),
        ];
    }

    /**
     * Takes the lock of the receipt without invoice of `$fingerprint` (its SHA-256 as it came; a photo is re-encoded after)
     * and refuses it when the company holds it anywhere but in the expenses of `$spared`, in a live line or in an expense
     * kept to ask for later, whoever's: the same ticket never pays twice (money M6). Meant inside the transaction that keeps
     * it: the lock is held until it ends.
     * ponytail: exact bytes only; another photo of the same ticket is a new file, left to whoever reviews it.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused receipt_used
     */
    public function claimReceipt(string $tenantId, string $fingerprint, array $spared): void
    {
        ReceiptLock::of($tenantId, $fingerprint);
        $this->checkReceipt($tenantId, $fingerprint, $spared);
    }

    /**
     * What `claimReceipt()` refuses, without its lock: for whoever already holds the locks of every receipt it moves.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused receipt_used
     */
    public function checkReceipt(string $tenantId, string $fingerprint, array $spared): void
    {
        if ($this->holder('receipt_sha256', $tenantId, $fingerprint, null, $spared) !== null) {
            throw new RequestRefused('receipt_used');
        }
    }

    /**
     * Who of the company holds the receipt of `$value` in `$column`, but the expenses of `$spared` (their ids, whichever
     * table they are in: a line keeps the id of the expense it was): a live line ('line'), an expense `$employeeId` keeps to
     * ask for later ('own'), one someone else keeps ('other'), or nobody (null). One statement, so one moment of both tables;
     * by the company it is given, never the current one (a raw query has no tenant scope).
     *
     * @param  'cfdi_uuid'|'receipt_sha256'  $column
     * @param  list<string>  $spared
     */
    private function holder(string $column, string $tenantId, string $value, ?string $employeeId, array $spared): mixed
    {
        $except = '{'.implode(',', $spared).'}';

        return DB::scalar(<<<SQL
            select case
                when exists (select 1 from expense_lines where tenant_id = ? and {$column} = ? and voided_at is null and id <> all (?::uuid[])) then 'line'
                when exists (select 1 from expense_drafts where tenant_id = ? and {$column} = ? and id <> all (?::uuid[]) and employee_id = ?) then 'own'
                when exists (select 1 from expense_drafts where tenant_id = ? and {$column} = ? and id <> all (?::uuid[])) then 'other'
            end
            SQL, [$tenantId, $value, $except, $tenantId, $value, $except, $employeeId, $tenantId, $value, $except]);
    }
}
