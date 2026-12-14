import { useState } from 'react';

/** The receipt the person is about to send from the phone, and the sheet that sends it. */
export type PortalReceipt = {
    open: boolean;
    setOpen: (open: boolean) => void;
    invoiced: boolean;
    setInvoiced: (invoiced: boolean) => void;
    /** The photo or PDF of the ticket, sent as `receipt_0` without an invoice. */
    photo: File | null;
    setPhoto: (photo: File | null) => void;
    /** The XML of the invoice, sent as `invoice_0`. */
    invoice: File | null;
    setInvoice: (invoice: File | null) => void;
    /** Opens the sheet with a file the camera or the phone gave: an XML as the invoice, anything else as the ticket. */
    take: (file: File) => void;
    /** Opens the sheet to pick the receipt there, with or without its invoice. */
    start: (invoiced: boolean) => void;
};

/** The names the receipt goes by: those of a request's first line, or those of an expense kept to ask for later. */
export type ReceiptNames = { invoice: string; receipt: string };

/** The names of a request's first line, as the server expects them (PortalExpenseRequest). */
export const FIRST_LINE_RECEIPT: ReceiptNames = {
    invoice: 'invoice_0',
    receipt: 'receipt_0',
};

/** What an expense kept to ask for later goes by (DraftRequest, DraftReceiptRequest). */
export const PENDING_RECEIPT: ReceiptNames = {
    invoice: 'invoice',
    receipt: 'receipt',
};

/** Whether a file is the XML of an invoice, by its type or its name. */
export function isInvoiceXml(file: { name: string; type: string }): boolean {
    return (
        file.type.includes('xml') || file.name.toLowerCase().endsWith('.xml')
    );
}

/**
 * The receipt of the line the person adds or replaces on the phone: the camera or the files may give it before the sheet
 * opens, so it lives here, not in the form; the form adds it when it is sent.
 */
export function usePortalReceipt(): PortalReceipt {
    const [open, setOpen] = useState(false);
    const [invoiced, setInvoiced] = useState(false);
    const [photo, setPhoto] = useState<File | null>(null);
    const [invoice, setInvoice] = useState<File | null>(null);

    return {
        open,
        setOpen,
        invoiced,
        setInvoiced,
        photo,
        setPhoto,
        invoice,
        setInvoice,
        take: (file) => {
            const xml = isInvoiceXml(file);
            setInvoiced(xml);
            (xml ? setInvoice : setPhoto)(file);
            setOpen(true);
        },
        start: (withInvoice) => {
            setInvoiced(withInvoice);
            setOpen(true);
        },
    };
}
