import { shortMoment } from '@/lib/attendance/corrections';
import type { AccessKey, AccessPerson } from '@/types';

/**
 * What kind of key it is, said plainly: a synced key lives in the person's passkey account, so it may be used from another
 * device of that account; one that cannot be backed up stays on this device.
 */
export function keyKind(synced: boolean): { label: string; hint: string } {
    return synced
        ? {
              label: 'Llave sincronizada',
              hint: 'Vive en la cuenta de llaves de acceso de la persona (iCloud, Google): puede usarse desde otro equipo de esa cuenta, no solo desde este teléfono.',
          }
        : {
              label: 'Solo este dispositivo',
              hint: 'La llave no sale de este equipo: para entrar desde otro, la persona necesita un enlace nuevo.',
          };
}

/** When a key was registered, and when it was last used or revoked. */
export function keyUse(
    key: Pick<AccessKey, 'registeredAt' | 'lastUsedAt' | 'revokedAt'>,
): string {
    const registered = `Registrada el ${shortMoment(key.registeredAt)}`;

    if (key.revokedAt !== null) {
        return `${registered} · revocada el ${shortMoment(key.revokedAt)}`;
    }

    return key.lastUsedAt === null
        ? `${registered} · aún sin usar`
        : `${registered} · usada el ${shortMoment(key.lastUsedAt)}`;
}

const REVOKED: Record<string, string> = {
    reissued: 'Se le mandó un acceso nuevo',
    revoked_by_hr: 'La revocó RH',
    not_me: 'La persona dijo «No fui yo»',
    left_company: 'Se dio de baja a la persona',
    replaced: 'La persona registró otro teléfono en la app',
    removed: 'La persona quitó este teléfono de la app',
};

/** Why a key stopped working, in words; null when it is not known. */
export function revokedReasonText(reason: string | null): string | null {
    return reason === null ? null : (REVOKED[reason] ?? null);
}

/** «1 llave anterior», «14 llaves anteriores». */
export function previousKeys(count: number): string {
    return count === 1 ? '1 llave anterior' : `${count} llaves anteriores`;
}

const STATUSES: Record<
    AccessPerson['status'],
    { label: string; variant: 'success' | 'warning' | 'secondary' }
> = {
    with_key: { label: 'Con llave', variant: 'success' },
    invited: { label: 'Invitada', variant: 'secondary' },
    not_invited: { label: 'Sin invitar', variant: 'warning' },
};

/** Where a person stands with their access, in a chip. */
export function accessStatus(status: AccessPerson['status']) {
    return STATUSES[status];
}

/** Where a person is on the road to their key, in a line: since when they have one, or what happened to their invitation. */
export function inviteCaption(
    person: Pick<AccessPerson, 'status' | 'link' | 'keys'>,
): string {
    const { link } = person;

    if (person.status === 'with_key') {
        const newest = person.keys.find((key) => key.revokedAt === null);

        return `Con llave desde el ${shortMoment(newest?.registeredAt ?? '')}`;
    }

    if (link?.state === 'sent') {
        return `Invitada el ${shortMoment(link.sentAt)} · vence en ${link.hoursLeft} h`;
    }

    if (link !== null) {
        return `La invitación del ${shortMoment(link.sentAt)} ya no abre`;
    }

    return person.keys.length > 0
        ? 'Sus llaves se revocaron: necesita una invitación nueva'
        : 'Aún no se le invita';
}

/** What to do about a person who has no key yet, or null when they have one. */
export function nextForPerson(
    person: Pick<
        AccessPerson,
        'status' | 'link' | 'hasEmail' | 'reachableByWhatsApp'
    >,
): string | null {
    if (person.status === 'with_key') {
        return null;
    }

    if (person.link?.state === 'sent') {
        return 'Esperando que abra su invitación.';
    }

    if (person.link !== null) {
        return 'La invitación ya no abre: envía otra.';
    }

    if (person.hasEmail) {
        return 'Tiene correo registrado: se le puede invitar.';
    }

    return person.reachableByWhatsApp
        ? 'Sin correo, pero le llega por WhatsApp: se le puede invitar.'
        : 'Sin correo no podemos enviarle la invitación: crea su enlace y entrégaselo.';
}

/** What revoking one key does: it stops at once with the sessions and the offline keys, the marks stay, and a lost phone is better reissued. */
export function revokeKeyText(owner: string, label: string): string {
    return `Con «${label}» ${owner} ya no podrá entrar ni marcar. Se cierran sus sesiones abiertas y su app deberá activarse otra vez para marcar sin conexión; entra de nuevo con sus otras llaves. Las marcas que ya hizo se conservan. Si perdió el teléfono, mejor reemite su acceso.`;
}

/** What reissuing a person's access does (CUJ 7): every key and session stops, and a new link goes to them or to RH. */
export function reissueText(
    person: Pick<AccessPerson, 'name' | 'hasEmail' | 'reachableByWhatsApp'>,
    linkHours: number,
): string {
    const reached = person.hasEmail ? 'a su correo' : 'por WhatsApp';
    const delivery =
        person.hasEmail || person.reachableByWhatsApp
            ? `Le llega ${reached} un enlace nuevo para crear su llave otra vez`
            : 'No tiene correo: verás el enlace nuevo una sola vez para entregárselo';

    return `Todas las llaves de ${person.name} dejan de servir y se cierran sus sesiones abiertas. ${delivery}; funciona una vez y vence en ${linkHours} h.`;
}

/** The invite button of a person and what it asks. With an invitation still open it says so and when: another one ends it. */
export function inviteAction(
    person: Pick<
        AccessPerson,
        'name' | 'hasEmail' | 'reachableByWhatsApp' | 'link'
    >,
    linkHours: number,
): { label: string; title: string; description: string; confirm: string } {
    const { name, link } = person;
    const reached = person.hasEmail || person.reachableByWhatsApp;
    const sentAt = link?.state === 'sent' ? shortMoment(link.sentAt) : null;

    if (sentAt !== null) {
        return reached
            ? {
                  label: 'Reenviar',
                  title: `¿Reenviar la invitación a ${name}?`,
                  description: `Ya le enviamos una invitación el ${sentAt}. Si la reenvías, esa deja de funcionar; la nueva funciona una vez y vence en ${linkHours} h.`,
                  confirm: 'Reenviar invitación',
              }
            : {
                  label: 'Crear otro enlace',
                  title: `¿Crear otro enlace para ${name}?`,
                  description: `Ya hay un enlace del ${sentAt}. Si creas otro, ese deja de funcionar; verás el nuevo una sola vez para entregárselo y vence en ${linkHours} h.`,
                  confirm: 'Crear otro enlace',
              };
    }

    const how = person.hasEmail
        ? 'Le llega a su correo'
        : 'No tiene correo: le llega por WhatsApp';
    const once = `Funciona una vez y vence en ${linkHours} h; si había otro pendiente, deja de funcionar.`;

    return {
        label: reached ? 'Invitar' : 'Crear enlace',
        title: `¿Invitar a ${name}?`,
        description: reached
            ? `${how}: lo abre en su teléfono y crea su llave de acceso. ${once}`
            : `No tiene correo: verás el enlace una sola vez para entregárselo. ${once}`,
        confirm: reached ? 'Enviar invitación' : 'Crear enlace',
    };
}
