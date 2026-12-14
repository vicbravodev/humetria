import { readablePhone } from '@/lib/phone';

/** Why a signup request did not arrive, besides a field to fix: a link that closed or paused, too many tries, no connection. */
export type SignupProblem = 'closed' | 'paused' | 'busy' | 'offline';

export function problemOf(status: number): SignupProblem {
    if (status === 404 || status === 410) {
        return 'closed';
    }

    if (status === 409) {
        return 'paused';
    }

    return status === 429 ? 'busy' : 'offline';
}

/**
 * Where the invitation goes once RH approves (board «Solicitud enviada»): by WhatsApp to the mobile when the company invites
 * that way and the person gave one, otherwise by email.
 */
export function invitationLine({
    whatsApp,
    mobile,
    email,
}: {
    whatsApp: boolean;
    mobile: string;
    email: string;
}): string {
    const lead = 'Cuando aprueben su alta le llegará la invitación';

    return whatsApp && mobile !== ''
        ? `${lead} por WhatsApp al ${readablePhone(mobile)}.`
        : `${lead} por correo a ${email}.`;
}
