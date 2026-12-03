import { Printer } from 'lucide-react';
import { useState } from 'react';
import BadgeCard from '@/components/attendance/badge-card';
import BadgePrintSheet from '@/components/attendance/badge-print-sheet';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';

/**
 * A badge just issued (or reissued), shown this once to print it (criterio 5.5): the card as it prints and the way to print it.
 * Mounted once per code, it opens by itself; closed, the code leaves the screen and is never shown again.
 */
export default function BadgeIssuedDialog({
    code,
    qr,
    name,
    center,
}: {
    code: string;
    qr: string;
    name: string;
    center: string;
}) {
    const [open, setOpen] = useState(true);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent className="max-h-[90svh] overflow-y-auto sm:max-w-md">
                <DialogTitle>{`Gafete de ${name} listo`}</DialogTitle>
                <DialogDescription>
                    Imprímelo ahora: el código no se vuelve a mostrar. Entrégalo
                    en mano.
                </DialogDescription>
                <BadgeCard code={code} qr={qr} name={name} center={center} />
                <DialogFooter className="gap-2">
                    <DialogClose asChild>
                        <Button variant="outline">Listo</Button>
                    </DialogClose>
                    <Button type="button" onClick={() => window.print()}>
                        <Printer aria-hidden />
                        Imprimir gafete
                    </Button>
                </DialogFooter>
            </DialogContent>
            {open && (
                <BadgePrintSheet
                    code={code}
                    qr={qr}
                    name={name}
                    center={center}
                />
            )}
        </Dialog>
    );
}
