import { useEffect, useState } from 'react';
import Logo from '@/components/humetria/logo';
import TabletHeader from '@/components/signatures/tablet-header';
import TabletStep from '@/components/signatures/tablet-step';
import { useIdleRest } from '@/hooks/use-idle-rest';
import { useNow } from '@/hooks/use-now';
import { useSigningTablet } from '@/hooks/use-signing-tablet';
import { useWakeLock } from '@/hooks/use-wake-lock';
import { clockOffset } from '@/lib/attendance/punch-view';
import type { TabletProps } from '@/types';

function idleText(identified: boolean, left: number | null): string | null {
    if (left === null) {
        return null;
    }

    return identified
        ? `Si no toca nada en ${left} s, la pantalla se cierra.`
        : `Si no toca nada en ${left} s, vuelve al código del centro.`;
}

/**
 * «Documentos por firmar» on the center's tablet (board «Tableta»), in the company's frame: the center and its clock, the step
 * the person is at, and the seal. After `idleSeconds` without a touch it forgets the person and asks for a badge again; with
 * nobody named, it goes back to the center's code. «Terminar» forgets them and goes back to the code at once: the history keeps
 * nothing of them (every step is in memory, never an address).
 */
export default function TabletScreen({
    company,
    center,
    idleSeconds,
    kioskUrl,
    urls,
    timezone,
    timezoneLabel,
    now: serverNow,
}: TabletProps) {
    useWakeLock();
    const tablet = useSigningTablet(urls);
    const [offset] = useState(() => clockOffset(serverNow, Date.now()));
    const now = useNow(1000);
    const identified = tablet.view.step !== 'badge';
    const leave = () => {
        tablet.rest();
        window.location.replace(kioskUrl);
    };
    // Shown again from the browser's history (back-forward cache): whoever was here is forgotten.
    const { rest } = tablet;
    useEffect(() => {
        const shown = (event: PageTransitionEvent) => {
            if (event.persisted) {
                rest();
            }
        };
        window.addEventListener('pageshow', shown);

        return () => window.removeEventListener('pageshow', shown);
    }, [rest]);
    const left = useIdleRest(
        idleSeconds,
        `${tablet.view.step}:${tablet.landed}`,
        identified ? tablet.rest : leave,
    );

    return (
        <main className="flex min-h-dvh flex-col gap-8 bg-background p-6 text-foreground sm:px-10 sm:py-6">
            <TabletHeader
                company={company}
                center={center}
                now={now + offset}
                timezone={timezone}
                timezoneLabel={timezoneLabel}
            />
            <section className="flex flex-1 items-start">
                <TabletStep
                    key={tablet.landed}
                    tablet={tablet}
                    idleSeconds={idleSeconds}
                    idle={idleText(identified, left)}
                    onLeave={leave}
                />
            </section>
            <footer className="flex justify-center">
                <Logo kind="seal" className="h-4" />
            </footer>
        </main>
    );
}
