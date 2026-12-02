import { useRef, useState } from 'react';
import KioskHandoffWays from '@/components/attendance/kiosk-handoff-ways';
import OneTimeLink from '@/components/humetria/one-time-link';
import { Button } from '@/components/ui/button';
import {
    Dialog,
    DialogClose,
    DialogContent,
    DialogDescription,
    DialogFooter,
    DialogTitle,
} from '@/components/ui/dialog';
import type { KioskHandoff } from '@/types';

/**
 * A screen just issued (or issued again), shown this once: how to open it on the tablet. Its QR for the tablet's camera,
 * the code to type without one, and the link to copy, with the warning that a chat's preview spends it. Mounted once per
 * link, it opens by itself.
 */
export default function KioskHandoffDialog({
    link,
    handoff,
}: {
    link: string;
    handoff: KioskHandoff;
}) {
    const [open, setOpen] = useState(true);
    // «Listo» takes the focus, not the link: copying it is the last resort.
    const done = useRef<HTMLButtonElement>(null);

    return (
        <Dialog open={open} onOpenChange={setOpen}>
            <DialogContent
                className="max-h-[90svh] overflow-y-auto sm:max-w-lg md:max-w-2xl"
                onOpenAutoFocus={(event) => {
                    event.preventDefault();
                    done.current?.focus();
                }}
            >
                <DialogTitle>{`Abre «${handoff.name}» en la tableta`}</DialogTitle>
                <DialogDescription>
                    Elige la forma que tengas a mano. Cualquiera funciona una
                    sola vez y no se vuelve a mostrar.
                </DialogDescription>
                <KioskHandoffWays handoff={handoff} />
                <OneTimeLink
                    id="kiosk-link"
                    label="O copia el enlace"
                    link={link}
                >
                    Funciona una sola vez. No lo mandes por chat ni por correo:
                    su vista previa lo abre y lo gasta. Si pasa, vuelve a
                    emitirlo.
                </OneTimeLink>
                <DialogFooter>
                    <DialogClose asChild>
                        <Button ref={done}>Listo</Button>
                    </DialogClose>
                </DialogFooter>
            </DialogContent>
        </Dialog>
    );
}
