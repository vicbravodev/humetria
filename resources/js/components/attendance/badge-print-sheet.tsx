import { createPortal } from 'react-dom';
import BadgeCard from '@/components/attendance/badge-card';

/**
 * The sheet a badge prints on (named page `badge`, app.css): hidden on screen and alone on paper, the page behind and its
 * dialog left off. The card to cut out, and under it, for RH, how to hand it over, never tuteando: paper speaks to nobody
 * in particular (#244). Never recorded (`ph-no-capture`); it lives only while the dialog that shows the code is open.
 */
export default function BadgePrintSheet({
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
    return createPortal(
        <div
            data-badge-sheet
            className="ph-no-capture hidden text-foreground [page:badge] print:block"
        >
            <div className="mx-auto flex max-w-md flex-col items-center gap-6">
                <div className="rounded-xl border-2 border-dashed p-3">
                    <BadgeCard
                        code={code}
                        qr={qr}
                        name={name}
                        center={center}
                    />
                </div>
                <p className="text-sm text-muted-foreground">
                    Recortar por la línea punteada.
                </p>
                <div className="flex flex-col gap-1 border-t pt-4 text-sm">
                    <p className="font-semibold">Para Recursos Humanos</p>
                    <p className="text-pretty text-muted-foreground">
                        Se entrega en mano: la primera vez que lo use, la
                        persona elige su PIN en la tableta, y quien lo tenga
                        antes podría elegirlo. Si se pierde, se repone desde su
                        página: este deja de servir al instante.
                    </p>
                </div>
            </div>
        </div>,
        document.body,
    );
}
