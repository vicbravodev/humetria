/**
 * How a person marks, in words, on RH's page of them (board Persona, «Cómo marca»): their phone, their badge for the center's
 * tablet (criterio 5.5) and the agreement. Never the badge's code: it is shown once, when issued, and only to print it.
 */

import type { PersonBadge } from '@/types';

const ZONE = 'America/Mexico_City';

const DAY = new Intl.DateTimeFormat('es-MX', {
    day: 'numeric',
    month: 'long',
    year: 'numeric',
    timeZone: ZONE,
});

const HOUR = new Intl.DateTimeFormat('es-MX', {
    hour: '2-digit',
    minute: '2-digit',
    hourCycle: 'h23',
    timeZone: ZONE,
});

/** «K7M2-Q9XR-4T8P»: the code as the badge prints it and the tablet asks for it, in groups of four. */
export function badgeCodeGroups(code: string): string {
    return (code.match(/.{1,4}/g) ?? []).join('-');
}

/** Since when the person has a badge, whether they chose their PIN, and until when it is locked (null when it is not). */
export function badgeLines(badge: PersonBadge): {
    since: string;
    pin: string;
    lock: string | null;
} {
    return {
        since: `Tiene gafete desde el ${DAY.format(new Date(badge.issuedAt))}.`,
        pin: badge.pinChosen
            ? 'Ya eligió su PIN.'
            : 'Aún no elige su PIN: lo elige en la tableta la primera vez que use el gafete.',
        lock:
            badge.lockedUntil === null
                ? null
                : `Bloqueado hasta las ${HOUR.format(new Date(badge.lockedUntil))} por cinco PIN equivocados seguidos.`,
    };
}

/** Their phone: with a key in use, or without one, and then whether a badge is their way to mark. */
export function phoneLine(device: boolean, badge: PersonBadge | null): string {
    if (device) {
        return 'Con su teléfono: tiene una llave de acceso en uso.';
    }

    return badge === null
        ? 'Aún no vincula su teléfono: no puede marcar hasta hacerlo o tener gafete.'
        : 'Sin teléfono vinculado: marca en la tableta del centro con su gafete y su PIN.';
}

/** The agreement in force: not yet accepted, accepted, or accepted with the badge and the PIN at the tablet (criterio 6.1). */
export function agreementLine(
    version: number | null,
    withBadge: boolean,
): string {
    if (version === null) {
        return 'Aún no acepta la versión vigente: se le pide antes de su siguiente marca.';
    }

    return withBadge
        ? `Aceptó la versión vigente (versión ${version}) con su gafete y su PIN en la tableta del centro.`
        : `Aceptó la versión vigente (versión ${version}).`;
}
