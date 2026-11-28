import { router } from '@inertiajs/react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import StageBar from '@/components/humetria/stage-bar';
import CandidateOfferCard from '@/components/recruitment/candidate-offer-card';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import type { CandidateApplication } from '@/types';

const BADGES = {
    active: undefined,
    hired: 'Contratación',
    withdrawn: 'Retirada',
    ended: 'Terminada',
} as const;

/** One application: the vacancy, its stage in the candidate's words, the offer in force and the way to withdraw. */
export default function CandidateApplicationCard({
    application,
}: {
    application: CandidateApplication;
}) {
    const active = application.state === 'active';
    const withdrawUrl = application.withdrawUrl;

    return (
        <>
            <section
                aria-labelledby={`application-${application.id}`}
                className="flex flex-col gap-3 rounded-[14px] border bg-card p-5"
            >
                <h2
                    id={`application-${application.id}`}
                    className="text-xl font-semibold"
                >
                    {application.vacancy}
                </h2>
                <div className="flex flex-wrap items-center gap-3">
                    <Badge variant={active ? 'default' : 'secondary'}>
                        {BADGES[application.state] ?? application.stage}
                    </Badge>
                    {active && (
                        <span className="text-base text-muted-foreground">
                            Etapa {application.step} de{' '}
                            {application.stages.length}
                        </span>
                    )}
                </div>
                {active && <StageBar states={application.stages} />}
                <p>{application.message}</p>
                {withdrawUrl !== null && (
                    <ConfirmDialog
                        trigger={
                            <Button
                                variant="ghost"
                                className="h-12 w-full text-base"
                            >
                                Retirar mi postulación
                            </Button>
                        }
                        title="¿Retirar su postulación?"
                        description={`Deja el proceso de ${application.vacancy}. La empresa ya no le tomará en cuenta para esta vacante.`}
                        confirmLabel="Retirar mi postulación"
                        dismissLabel="Volver"
                        onConfirm={() => router.post(withdrawUrl)}
                    />
                )}
            </section>
            {application.offer !== null && (
                <CandidateOfferCard
                    id={application.id}
                    offer={application.offer}
                />
            )}
        </>
    );
}
