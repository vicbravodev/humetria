import { Link } from '@inertiajs/react';
import AgreementCard from '@/components/attendance/agreement-card';
import { Button } from '@/components/ui/button';
import { AGREEMENT_SIGNS } from '@/lib/attendance/punch-agreement';
import type { Agreement } from '@/lib/attendance/punch-agreement';

/**
 * Before the first mark, or when its text changed (criterio 5.1): the agreement whole, in a card that scrolls inside the
 * screen, and two actions at its foot. It is signed apart, with its acta, at «Documentos por firmar» of this same screen (the
 * badge, the PIN and the stroke); «Ahora no» goes on without it (a mark asks for it again).
 */
export default function KioskAgreementStep({
    agreement,
    idle,
    signUrl,
    onLater,
}: {
    agreement: Agreement;
    idle: string | null;
    signUrl: string;
    onLater: () => void;
}) {
    return (
        <div className="mx-auto flex max-h-full min-h-0 w-full max-w-2xl flex-col gap-5">
            <div className="flex flex-col gap-2">
                <p className="text-base font-medium text-primary">
                    Acuerdo de registro · versión {agreement.version}
                </p>
                <h1 className="text-title-portal text-balance sm:text-report-title">
                    Antes de marcar, firme el acuerdo
                </h1>
                <p className="text-lg text-muted-foreground">
                    Léalo completo. Se firma en «Documentos por firmar» con su
                    gafete, su PIN y su firma trazada. Lo puede pedir impreso a
                    Recursos Humanos.
                </p>
            </div>
            <section
                aria-label="Texto del acuerdo"
                tabIndex={0}
                className="min-h-0 flex-1 overflow-y-auto rounded-xl focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
            >
                <AgreementCard
                    body={`${agreement.body}\n\n${AGREEMENT_SIGNS}`}
                />
            </section>
            <div className="sticky bottom-0 grid gap-3 border-t bg-background pt-4 pb-3 sm:grid-cols-2">
                <Button
                    size="lg"
                    className="h-14 text-lead font-semibold"
                    asChild
                >
                    <Link href={signUrl}>Firmar el acuerdo</Link>
                </Button>
                <Button
                    variant="outline"
                    size="lg"
                    className="h-14 text-lead"
                    onClick={onLater}
                >
                    Ahora no
                </Button>
            </div>
            {idle !== null && (
                <p className="text-center text-base text-muted-foreground tabular-nums">
                    {idle}
                </p>
            )}
        </div>
    );
}
