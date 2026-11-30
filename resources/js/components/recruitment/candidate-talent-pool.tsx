import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useSingleSend } from '@/hooks/use-single-send';
import type { CandidateStatusProps } from '@/types';

/**
 * «Bolsa de talento»: until when the company keeps their data for other vacancies, the renewal that the email 30 days
 * before asks for, and leaving it at once (C-08). That the data is erased when it ends is said only when the pool is what
 * keeps it.
 */
export default function CandidateTalentPool({
    talentPool,
}: {
    talentPool: NonNullable<CandidateStatusProps['talentPool']>;
}) {
    const { sending, send } = useSingleSend();
    const [leaving, setLeaving] = useState(false);

    return (
        <section aria-labelledby="pool" className="flex flex-col gap-3">
            <h2 id="pool" className="text-h3">
                Bolsa de talento
            </h2>
            <p>
                Nos permitió conservar sus datos para tomarle en cuenta en otras
                vacantes hasta el {talentPool.until}.
                {talentPool.erasesAtEnd &&
                    ' Si no lo renueva, los borraremos al vencer.'}
            </p>
            <div className="grid gap-2.5 md:grid-cols-2">
                <Button
                    variant="outline"
                    className="h-12 w-full text-base"
                    disabled={sending}
                    onClick={() => send(talentPool.renewUrl)}
                >
                    Renovar mi permiso
                </Button>
                <Button
                    variant="ghost"
                    className="h-12 w-full text-base"
                    disabled={sending}
                    onClick={() => setLeaving(true)}
                >
                    Salir de la bolsa de talento
                </Button>
            </div>
            <ConfirmDialog
                open={leaving}
                onOpenChange={setLeaving}
                onConfirm={() => send(talentPool.leaveUrl)}
                title="¿Salir de la bolsa de talento?"
                description="Ya no le tomaremos en cuenta para otras vacantes. Sus postulaciones siguen igual; al terminar su proceso, guardamos sus datos solo el plazo normal y luego los borramos."
                confirmLabel="Salir de la bolsa"
                dismissLabel="Volver"
            />
        </section>
    );
}
