import type { AttendancePersonProps } from '@/types';

/** How a person marks and whether they accepted the agreement in force: what they need before their next mark. */
export default function PersonMarkingFacts({
    device,
    agreementVersion,
}: Pick<AttendancePersonProps, 'device' | 'agreementVersion'>) {
    return (
        <div className="grid gap-4 md:grid-cols-2">
            <section className="flex flex-col gap-1 card p-4 md:p-6">
                <h2 className="text-card-title">Cómo marca</h2>
                <p className="text-sm text-muted-foreground">
                    {device
                        ? 'Con su teléfono: tiene una llave de acceso en uso.'
                        : 'Aún no vincula su teléfono: no puede marcar hasta hacerlo.'}
                </p>
            </section>
            <section className="flex flex-col gap-1 card p-4 md:p-6">
                <h2 className="text-card-title">Acuerdo del registro</h2>
                <p className="text-sm text-muted-foreground">
                    {agreementVersion === null
                        ? 'Aún no acepta la versión vigente: se le pide antes de su siguiente marca.'
                        : `Aceptó la versión vigente (versión ${agreementVersion}).`}
                </p>
            </section>
        </div>
    );
}
