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
 * person's work center, never held by another live line of the company), the fingerprint of a receipt without invoice,
 * its files kept, and the same ticket never proving two live lines. What the line asks of it (its amount) stays with
 * whoever attaches it.
 */
final readonly class ReceiptIntake
{
    public function __construct(
        private ReceiptFiles $files,
        private Roster $roster,
        private WorkCenters $workCenters,
    ) {}

    /**
     * What the invoice (its bytes) says, once it is to the company and unused by any line but `$lineId`; nothing is stored.
     *
     * @throws RequestRefused invoice_unreadable (the UnreadableCfdi as its previous), invoice_other_company or invoice_used
     */
    public function invoice(string $xml, string $employeeId, string $lineId): CfdiFacts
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

        // The line's own invoice, sent again (with the PDF it lacked), is still its own; a voided line holds none.
        if (ExpenseLine::query()->where('cfdi_uuid', $invoice->uuid)->whereNull('voided_at')->whereKeyNot($lineId)->exists()) {
            throw new RequestRefused('invoice_used');
        }

        return $invoice;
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
     * The same receipt without invoice (its SHA-256 as it came; a photo is re-encoded after) never proves two live lines of
     * the company: the same ticket never pays twice (money M6). The photo speaks for the line when both come.
     * ponytail: exact bytes only; another photo of the same ticket is a new file, left to whoever reviews it.
     *
     * @throws RequestRefused receipt_used
     */
    public function refuseUsedReceipt(string $fingerprint, string $lineId): void
    {
        if (ExpenseLine::query()->where('receipt_sha256', $fingerprint)->whereNull('voided_at')->whereKeyNot($lineId)->exists()) {
            throw new RequestRefused('receipt_used');
        }
    }
}
