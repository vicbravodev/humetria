import { Camera, Keyboard } from 'lucide-react';
import type { KioskHandoff } from '@/types';

/** «482 913»: the six digits in two groups, to read aloud and type. */
function grouped(code: string): string {
    return `${code.slice(0, 3)} ${code.slice(3)}`;
}

/**
 * The two ways a new screen reaches its tablet without the link going through a chat: the tablet's camera reads the link's
 * QR, or, without a camera, the tablet opens the address and types the code.
 */
export default function KioskHandoffWays({
    handoff,
}: {
    handoff: KioskHandoff;
}) {
    const address = handoff.codeUrl.replace(/^https?:\/\//u, '');

    return (
        // The QR and the code are a credential while they live: never in a recording.
        <div className="ph-mask grid gap-4 sm:grid-cols-2">
            <section className="flex flex-col items-start gap-3 rounded-lg border bg-card p-4">
                <h3 className="flex items-center gap-2 font-medium">
                    <Camera aria-hidden className="size-4" />
                    Con la cámara de la tableta
                </h3>
                <img
                    src={handoff.qr}
                    alt={`Código QR del enlace de «${handoff.name}»`}
                    className="size-40 rounded-md border"
                />
                <p className="text-sm text-pretty text-muted-foreground">
                    Apunta la cámara de la tableta a este código. Es la forma
                    más segura: el enlace no pasa por ningún chat.
                </p>
            </section>
            <section className="flex flex-col items-start gap-3 rounded-lg border bg-card p-4">
                <h3 className="flex items-center gap-2 font-medium">
                    <Keyboard aria-hidden className="size-4" />
                    Sin cámara: escribe este código
                </h3>
                <p className="text-sm text-muted-foreground">
                    En el navegador de la tableta abre
                </p>
                <p
                    data-slot="kiosk-code-address"
                    className="font-mono text-sm break-all"
                >
                    {address}
                </p>
                {handoff.code === null ? (
                    <p className="text-sm text-muted-foreground">
                        No se pudo dar un código: usa el QR o el enlace.
                    </p>
                ) : (
                    <>
                        <p className="text-sm text-muted-foreground">
                            y escribe:
                        </p>
                        <p
                            data-slot="kiosk-activation-code"
                            className="text-h1 tabular-nums"
                        >
                            {grouped(handoff.code)}
                        </p>
                        <p className="text-sm text-muted-foreground">
                            {`Vence en ${handoff.codeMinutes} min o al usarse.`}
                        </p>
                    </>
                )}
            </section>
        </div>
    );
}
