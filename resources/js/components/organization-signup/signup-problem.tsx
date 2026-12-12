import Notice from '@/components/humetria/notice';
import SaveError from '@/components/humetria/save-error';
import type { SignupProblem as Problem } from '@/lib/organization/signup-form';

/** Why the request did not arrive, above the form that still holds what the person wrote. */
export default function SignupProblem({
    problem,
    processing,
    onRetry,
}: {
    problem: Problem;
    processing: boolean;
    onRetry: () => void;
}) {
    if (problem === 'closed') {
        return (
            <Notice>
                <strong>Este enlace ya no recibe solicitudes.</strong> Pida a
                Recursos Humanos el enlace o el cartel vigente.
            </Notice>
        );
    }

    if (problem === 'paused') {
        return (
            <Notice>
                <strong>Este enlace está pausado por ahora.</strong> Lo que
                escribió sigue aquí: inténtelo más tarde.
            </Notice>
        );
    }

    if (problem === 'busy') {
        return (
            <Notice>
                <strong>Llegaron muchas solicitudes desde su conexión.</strong>{' '}
                Lo que escribió sigue aquí: inténtelo de nuevo en una hora.
            </Notice>
        );
    }

    return <SaveError formal onRetry={onRetry} processing={processing} />;
}
