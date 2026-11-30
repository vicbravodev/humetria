import { describeDate } from '@/lib/calendar-date';
import type { ContractAcknowledgement } from '@/types';

/** The line «Contrato» shows RH about the acknowledgement the person signs in their portal. */
export function acknowledgementText(
    acknowledgement: ContractAcknowledgement,
): string {
    const day =
        acknowledgement.on === null
            ? undefined
            : describeDate(acknowledgement.on);

    switch (acknowledgement.state) {
        case 'signed':
            return day === undefined
                ? 'Acuse firmado'
                : `Acuse firmado el ${day}`;
        case 'outdated':
            return 'Acuse pendiente: cambiaste los términos después de su acuse';
        default:
            return 'Acuse pendiente en su portal';
    }
}
