<?php

declare(strict_types=1);

namespace App\Modules\Expenses\Support;

use App\Modules\Expenses\Data\CfdiFacts;
use App\Modules\Expenses\Exceptions\RequestRefused;
use App\Modules\Expenses\Exceptions\UnreadableCfdi;
use App\Modules\Expenses\Models\ExpenseLine;
use App\Modules\Organization\Contracts\Roster;
use App\Modules\Tenancy\Contracts\WorkCenters;

/**
 * What a receipt is, apart from the line it proves (diseño §5.3): its invoice read and checked (to the company of the
 * person's work center), the fingerprint of a receipt without invoice, its files kept, and the invoice or the ticket never
 * held by another live line of the company. Whether someone holds it is checked inside the transaction that keeps it, with
 * the lock of the receipt taken first (ReceiptLock, plan «Por enviar» §4): two at once never both pass it. What the line
 * asks of it (its amount) stays with whoever attaches it.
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

        $workCenterId = $this->roster->find($employeeId)?->workCenterId;
        $company = $workCenterId === null ? null : $this->workCenters->profile($workCenterId)?->rfc;

        // The company's RFC is kept as the SAT writes it (tenants_rfc_format), as the reader gives the receiver's.
        if ($company === null || $company !== $invoice->receiverRfc) {
            throw new RequestRefused('invoice_other_company');
        }

        return $invoice;
    }

    /**
     * Takes the lock of the invoice of `$uuid` and refuses it when a live line of the company holds it, but those of
     * `$spared` (the line's own invoice, sent again with the PDF it lacked, is still its own; a voided line holds none).
     * Meant inside the transaction that keeps it: the lock is held until it ends.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused invoice_used
     */
    public function claimInvoice(string $tenantId, string $uuid, array $spared): void
    {
        ReceiptLock::of($tenantId, $uuid);

        if (ExpenseLine::query()->where('cfdi_uuid', $uuid)->whereNull('voided_at')->whereKeyNot($spared)->exists()) {
            throw new RequestRefused('invoice_used');
        }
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
     * and refuses it when a live line of the company holds it, but those of `$spared`: the same ticket never pays twice
     * (money M6). Meant inside the transaction that keeps it: the lock is held until it ends.
     * ponytail: exact bytes only; another photo of the same ticket is a new file, left to whoever reviews it.
     *
     * @param  list<string>  $spared
     *
     * @throws RequestRefused receipt_used
     */
    public function claimReceipt(string $tenantId, string $fingerprint, array $spared): void
    {
        ReceiptLock::of($tenantId, $fingerprint);

        if (ExpenseLine::query()->where('receipt_sha256', $fingerprint)->whereNull('voided_at')->whereKeyNot($spared)->exists()) {
            throw new RequestRefused('receipt_used');
        }
    }
}
