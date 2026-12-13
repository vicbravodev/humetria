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
 * read in the background, and the dialog stays open to read it.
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
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-lg">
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
