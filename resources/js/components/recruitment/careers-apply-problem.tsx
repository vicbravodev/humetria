import Notice from '@/components/humetria/notice';
import SaveError from '@/components/humetria/save-error';
import type { ApplyProblem } from '@/hooks/use-careers-apply';

/** Why the application did not arrive, above the form that still holds what the person wrote (estado «error de postulación»). */
export default function CareersApplyProblem({
    problem,
    processing,
    onRetry,
}: {
    problem: ApplyProblem;
    processing: boolean;
    onRetry: () => void;
}) {
    if (problem === 'closed') {
        return (
            <Notice>
                <strong>Esta vacante ya no recibe postulaciones.</strong> Vea
                las otras vacantes de la empresa.
            </Notice>
        );
    }

    if (problem === 'busy') {
        return (
            <Notice>
                <strong>
                    Llegaron muchas postulaciones desde su conexión.
                </strong>{' '}
                Lo que escribió sigue aquí: inténtelo de nuevo en una hora.
            </Notice>
        );
    }

    return (
        <div className="flex flex-col gap-4">
            <SaveError formal onRetry={onRetry} processing={processing} />
            <Notice>
                <strong>Lo que escribió sigue aquí.</strong> Su nombre, correo,
                respuestas y CV se quedan en esta página: vuelva a enviar cuando
                tenga señal.
            </Notice>
        </div>
    );
}
