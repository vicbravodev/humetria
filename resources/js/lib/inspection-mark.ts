import type { InspectionItem } from '@/types';

/** The color of the CircleDashed of what is not shown yet: neutral when nothing is registered to judge it by, red when it is missing. */
export function missingMark(state: InspectionItem['state']): {
    label: string;
    className: string;
} {
    return state === 'pending'
        ? { label: 'Sin registros', className: 'text-muted-foreground' }
        : { label: 'Falta', className: 'text-risk-alto' };
}
