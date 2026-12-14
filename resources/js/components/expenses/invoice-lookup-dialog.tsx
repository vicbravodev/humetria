import { FileSearch } from 'lucide-react';
import { useState } from 'react';
import InvoiceLookupAnswer from '@/components/expenses/invoice-lookup-answer';
import InputError from '@/components/humetria/input-error';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
    DialogTrigger,
} from '@/components/ui/dialog';
import { Input } from '@/components/ui/input';
import { Label } from '@/components/ui/label';
import { useInvoiceLookup } from '@/hooks/use-invoice-lookup';

/**
 * «Buscar factura por folio» (C-08): accounting types the folio fiscal of an invoice refused as someone else's and reads,
 * without leaving the list, who has it. Laid out as the form dialogs (FormDialog), with a form of its own: the answer is
 * read in the background, and the dialog stays open to read it. The folio is 36 characters: the field writes them in a
 * monospaced face sized to the width of the screen (never under 11 px, 16 px at most) so a phone reads it whole.
 */
export default function InvoiceLookupDialog() {
    const lookup = useInvoiceLookup();
    const [open, setOpen] = useState(false);

    return (
        <Dialog
            open={open}
            onOpenChange={(next) => {
                setOpen(next);

                if (!next) {
                    lookup.reset();
                }
            }}
        >
            <DialogTrigger asChild>
                <Button variant="outline">
                    <FileSearch aria-hidden />
                    Buscar factura por folio
                </Button>
            </DialogTrigger>
            <DialogContent className="max-h-[90svh] max-w-[calc(100%-1rem)] overflow-y-auto p-4 sm:max-w-lg sm:p-6">
                <DialogTitle>Buscar factura por folio</DialogTitle>
                <DialogDescription>
                    Escribe el folio fiscal (UUID) de la factura para saber
                    quién la tiene. Cada búsqueda queda en la bitácora.
                </DialogDescription>
                <form
                    noValidate
                    className="grid gap-6"
                    onSubmit={(event) => {
                        event.preventDefault();
                        lookup.find();
                    }}
                >
                    <div className="grid gap-2">
                        <Label htmlFor="invoice-folio">
                            Folio fiscal (UUID)
                        </Label>
                        <Input
                            id="invoice-folio"
                            name="folio"
                            value={lookup.folio}
                            onChange={(event) =>
                                lookup.setFolio(event.target.value)
                            }
                            maxLength={50}
                            className="px-1.5 font-mono text-[length:min(1rem,max(0.6875rem,calc((100vw-3.875rem)/23.2)))]"
                            autoComplete="off"
                            spellCheck={false}
                            aria-invalid={
                                lookup.error === undefined ? undefined : true
                            }
                        />
                        <InputError message={lookup.error} />
                    </div>
                    {lookup.result !== null && (
                        <InvoiceLookupAnswer result={lookup.result} />
                    )}
                    <DialogFooter className="gap-2">
                        <DialogClose asChild>
                            <Button variant="outline">Cerrar</Button>
                        </DialogClose>
                        <Button type="submit" loading={lookup.processing}>
                            Buscar
                        </Button>
                    </DialogFooter>
                </form>
            </DialogContent>
        </Dialog>
    );
}
