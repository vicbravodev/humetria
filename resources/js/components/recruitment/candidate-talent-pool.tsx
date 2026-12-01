import { Briefcase } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import SettingRow from '@/components/humetria/setting-row';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { useSingleSend } from '@/hooks/use-single-send';
import type { CandidateStatusProps } from '@/types';

/**
 * «Bolsa de talento» (C-08): until when the company keeps their data for other vacancies, the renewal that the email 30
 * days before asks for, and leaving it at once. That the data is erased when it ends is said only when the pool is what
 * keeps it.
 */
export default function CandidateTalentPool({
    talentPool,
}: {
    talentPool: NonNullable<CandidateStatusProps['talentPool']>;
}) {
    const { sending, send } = useSingleSend();
    const [leaving, setLeaving] = useState(false);
    const ends = talentPool.erasesAtEnd
        ? ' Si no lo renueva, los borraremos al vencer.'
        : '';

    return (
        <section aria-labelledby="pool" className="flex flex-col gap-3">
            <h2 id="pool" className="text-h3">
                Bolsa de talento
            </h2>
            <div className="card p-6 [&>section]:border-t-0 [&>section]:pt-0">
                <SettingRow
                    icon={Briefcase}
                    title="Le tomamos en cuenta para otras vacantes"
                    status={<Badge>Vigente</Badge>}
                    description={`Nos permitió conservar sus datos hasta el ${talentPool.until}.${ends} Puede renovarlo o salir cuando quiera.`}
                    action={
                        <div className="flex flex-wrap gap-2">
                            <Button
                                variant="outline"
                                className="max-md:h-12 max-md:text-base"
                                disabled={sending}
                                onClick={() => send(talentPool.renewUrl)}
                            >
                                Renovar mi permiso
                            </Button>
                            <Button
                                variant="ghost"
                                className="max-md:h-12 max-md:text-base"
                                disabled={sending}
                                onClick={() => setLeaving(true)}
                            >
                                Salir de la bolsa
                            </Button>
                        </div>
                    }
                />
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
