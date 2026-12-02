import { countOf } from '@/lib/plural';
import type {
    NoticePreference,
    NoticeTopicKey,
    NoticeTopicRow,
    PortalNoticeTopicKey,
} from '@/types';

/** What each topic sends, in a line, and why a person cannot mute it when that is so (the approved design of «Avisos»). */
export const TOPIC_COPY: Record<
    NoticeTopicKey,
    { about: string; lockedReason: string | null }
> = {
    attendance: {
        about: 'Semana por confirmar, salida sin registrar y correcciones. La respuesta a una objeción llega siempre.',
        lockedReason: null,
    },
    leave: {
        about: 'Respuesta a sus solicitudes, días disponibles y días por vencer.',
        lockedReason: null,
    },
    expenses: {
        about: 'Anticipos, reembolsos, comprobantes y pagos. Un plazo vencido o un saldo por devolver llega siempre.',
        lockedReason: null,
    },
    approvals: {
        about: 'A jefes: solicitudes de vacaciones y gastos de su equipo.',
        lockedReason: 'Hay una decisión pendiente de un jefe',
    },
    documents: {
        about: 'Política por confirmar, evaluación de su puesto y teletrabajo.',
        lockedReason: 'Piden acuse con plazo legal',
    },
    survey_results: {
        about: 'Lo que hará la empresa a partir de la encuesta de clima.',
        lockedReason: null,
    },
    wellbeing: {
        about: 'Un aviso privado de RH en su portal personal.',
        lockedReason: 'Puede ser un aviso de apoyo de RH',
    },
    onboarding: {
        about: 'Documentos por subir, contrato y su primer día.',
        lockedReason: 'Tiene documentos y fecha de ingreso',
    },
    recruitment: {
        about: 'A candidatos: novedades, entrevistas y propuestas.',
        lockedReason: null,
    },
    survey_invitations: {
        about: 'NOM-035, Ley Silla, clima y encuestas propias, con su enlace personal.',
        lockedReason: 'La NOM-035 tiene plazos',
    },
};

const money = new Intl.NumberFormat('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

const price = new Intl.NumberFormat('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 4,
});

/** «$0.17 MXN»: what one message costs, with the centavos and the fractions of them that matter. */
export function messagePrice(value: {
    micros: number;
    currency: string;
}): string {
    return `$${price.format(value.micros / 1_000_000)} ${value.currency}`;
}

/** «≈ $70.04»: the approximate cost of a topic in a month, or «—» without messages to go by. */
export function topicCost(micros: number | null): string {
    return micros === null
        ? '—'
        : `≈ $${money.format(Math.round(micros / 10_000) / 100)}`;
}

/** «6 personas», «Nadie», or «—» for a topic nobody may mute. */
export function mutedLabel(row: NoticeTopicRow): string {
    if (!row.personMayMute) {
        return '—';
    }

    return row.mutedCount === 0
        ? 'Nadie'
        : countOf(row.mutedCount, 'persona', 'personas');
}

/** What is sent when «Avisos» is saved: every topic with its two choices. */
export function noticesPayload(rows: NoticeTopicRow[]) {
    return {
        topics: rows.map((row) => ({
            topic: row.topic,
            whatsapp_enabled: row.whatsAppEnabled,
            person_can_mute: row.personMayMute && row.personCanMute,
        })),
    };
}

/** What each topic of «Mis avisos» brings the person, in usted (the approved design of the portal); recruitment and survey invitations are not shown there. */
export const PERSON_TOPIC_ABOUT: Record<PortalNoticeTopicKey, string> = {
    attendance:
        'Su semana por confirmar, una salida sin registrar y las respuestas a sus correcciones. Si le responden una objeción, le llega siempre.',
    leave: 'La respuesta a sus solicitudes, sus días disponibles y los que están por vencer.',
    expenses:
        'Sus anticipos, reembolsos y comprobantes. Un plazo vencido o un saldo por devolver le llega siempre.',
    approvals: 'Solicitudes de su equipo que le toca responder.',
    documents:
        'Políticas por confirmar, la evaluación de su puesto y el teletrabajo.',
    survey_results: 'Lo que hará su empresa a partir de la encuesta de clima.',
    wellbeing: 'Un aviso privado de RH en su portal.',
    onboarding: 'Documentos por subir, su contrato y su primer día.',
};

/** Why «Mis avisos» could not be saved: what was wrong with the list, or with the first of its topics that was. */
export function noticePreferencesError(
    errors: Partial<Record<string, string>>,
): string | undefined {
    return (
        errors['muted'] ??
        Object.entries(errors).find(([key]) => key.startsWith('muted.'))?.[1]
    );
}

/** What the form of «Mis avisos» starts with: the topics the person muted and may still mute. */
export function initialMuted(
    topics: NoticePreference[],
): PortalNoticeTopicKey[] {
    return topics.filter((t) => t.canMute && t.muted).map((t) => t.topic);
}
