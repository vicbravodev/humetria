import { planUsage } from '@/lib/limits';
import type { ProfileHire } from '@/types';

const PEOPLE = { singular: 'persona', plural: 'personas' };

/** A full plan stops a hire; a move of someone who already works here takes no seat, so nothing stops it. */
export function hireBlocked(
    hire: Pick<ProfileHire, 'internal' | 'limit'>,
): boolean {
    return (
        !hire.internal &&
        hire.limit !== null &&
        planUsage(hire.limit, PEOPLE).full
    );
}

/** What «Contratar» will really do, said before it does it. */
export function hireDescription(internal: boolean): string {
    return internal
        ? 'Se registra el cambio de puesto, con el centro y el jefe de la vacante. Ya trabaja en la empresa: no se da de alta otra vez, no ocupa un lugar del plan ni recibe una invitación nueva al portal.'
        : 'Al contratar se da de alta como empleado, se abre su expediente de ingreso y recibe su invitación al portal.';
}
