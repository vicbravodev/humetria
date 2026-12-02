import { describeDate } from '@/lib/calendar-date';
import { rangeText } from '@/lib/recruitment/requisitions';
import type {
    ProfileAi,
    ProfileConsent,
    ProfileDisposition,
    ProfileOffer,
    ProfilePrivacy,
    ProfileScorecard,
    ProfileVerdict,
} from '@/types';

export type BadgeTone =
    | 'default'
    | 'secondary'
    | 'success'
    | 'warning'
    | 'destructive';

type Tag = { label: string; variant: BadgeTone };

const DISPOSITIONS: Record<ProfileDisposition, Tag> = {
    active: { label: 'Activa', variant: 'default' },
    rejected: { label: 'Rechazada', variant: 'secondary' },
    withdrawn: { label: 'Retirada', variant: 'secondary' },
    hired: { label: 'Contratada', variant: 'success' },
    closed: { label: 'Vacante cerrada', variant: 'secondary' },
};

const VERDICTS: Record<ProfileVerdict, Tag> = {
    meets: { label: 'Cumple', variant: 'success' },
    partial: { label: 'Parcial', variant: 'warning' },
    does_not_meet: { label: 'No cumple', variant: 'destructive' },
    no_data: { label: 'Sin dato', variant: 'secondary' },
};

const RECOMMENDATIONS: Record<ProfileScorecard['recommendation'], Tag> = {
    strong_no: { label: 'Definitivamente no', variant: 'destructive' },
    no: { label: 'No', variant: 'warning' },
    yes: { label: 'Sí', variant: 'success' },
    strong_yes: { label: 'Definitivamente sí', variant: 'success' },
};

const PURPOSES: Record<ProfileConsent['purpose'], string> = {
    process: 'Proceso de selección',
    talent_pool: 'Bolsa de talento',
    ai_assessment_notice: 'IA de apoyo',
    whatsapp: 'Avisos por WhatsApp',
};

const REQUESTS: Record<ProfilePrivacy['requests'][number]['type'], string> = {
    access: 'Acceso',
    rectification: 'Rectificación',
    cancellation: 'Cancelación',
    opposition: 'Oposición',
};

const OFFER_STATES: Record<string, string> = {
    draft: 'Borrador',
    pending_approval: 'Por aprobar',
    approved: 'Aprobada',
    sent: 'Enviada',
    accepted: 'Aceptada',
    declined: 'Declinada',
    withdrawn: 'Retirada',
    superseded: 'Reemplazada',
};

export function dispositionTag(disposition: ProfileDisposition): Tag {
    return DISPOSITIONS[disposition];
}

export function verdictTag(verdict: ProfileVerdict): Tag {
    return VERDICTS[verdict];
}

export function recommendationTag(
    recommendation: ProfileScorecard['recommendation'],
): Tag {
    return RECOMMENDATIONS[recommendation];
}

/** «En Filtro · desde el 18 de noviembre de 2026», or what became of it. */
export function applicationLine(
    application: {
        stage: string;
        disposition: ProfileDisposition;
        appliedOn: string;
    },
    /** Whether the candidate accepted the offer of this application: then it says so, as the header and the board do. */
    accepted = false,
): string {
    const since = describeDate(application.appliedOn) ?? application.appliedOn;

    if (application.disposition !== 'active') {
        return `${application.stage} · se postuló el ${since}`;
    }

    return accepted
        ? `Aceptó la oferta · desde el ${since}`
        : `En ${application.stage} · desde el ${since}`;
}

/** «1 parcial · 1 no cumple · 1 sin dato»: what is not met, nothing when everything is. */
export function aiBreakdown(ai: ProfileAi): string {
    return [
        ai.partial > 0 ? `${ai.partial} parcial` : null,
        ai.notMet > 0 ? `${ai.notMet} no cumple` : null,
        ai.noData > 0 ? `${ai.noData} sin dato` : null,
    ]
        .filter((part) => part !== null)
        .join(' · ');
}

/** «3.2 de 4», or a dash before any score. */
export function averageText(average: number | null): string {
    return average === null
        ? '—'
        : `${average.toLocaleString('es-MX', { maximumFractionDigits: 1 })} de 4`;
}

/** «Proceso de selección: aceptó el 18 de noviembre de 2026 (aviso versión 3).» */
export function consentLine(consent: ProfileConsent): string {
    const on = describeDate(consent.givenOn) ?? consent.givenOn;
    const what =
        consent.purpose === 'ai_assessment_notice'
            ? consent.revoked
                ? `se le avisó el ${on} y se opuso`
                : `se le avisó el ${on} y no se opuso`
            : consent.revoked
              ? `aceptó el ${on} y luego lo retiró`
              : `aceptó el ${on}`;

    return `${PURPOSES[consent.purpose]}: ${what} (aviso versión ${consent.version}).`;
}

/** What the AI may do with the CV, said once. */
export function aiPrivacyLine(ai: ProfilePrivacy['ai']): string {
    switch (ai) {
        case 'allowed':
            return 'La IA puede leer su CV: se le avisó y no se opuso.';
        case 'opposed':
            return 'Se opuso a la evaluación con IA: su CV no se evalúa.';
        case 'pending':
            return 'Aún no le llega el aviso de la IA: su CV no se evalúa hasta entonces.';
    }
}

/** «Rectificación · vence el 15 de diciembre de 2026». */
export function requestLine(
    request: ProfilePrivacy['requests'][number],
): string {
    return `${REQUESTS[request.type]} · vence el ${describeDate(request.dueOn) ?? request.dueOn}`;
}

/** «Versión 2 · Enviada · $18,500.00 MXN al mes · entra el 7 de diciembre de 2026». */
export function offerLine(offer: ProfileOffer): string {
    const salary = rangeText(
        {
            min: offer.salaryCents,
            max: offer.salaryCents,
            unit: offer.salaryUnit,
        },
        true,
    );

    return `Versión ${offer.version} · ${OFFER_STATES[offer.status] ?? offer.status} · ${salary} · entra el ${describeDate(offer.startOn) ?? offer.startOn}`;
}

/** What leads the header of a candidate once there is an offer: hire it, look at it while it is in play, or the file of the hire. */
export type ProfileLead = 'hire' | 'offer' | 'onboarding';

const IN_PLAY = ['draft', 'pending_approval', 'approved', 'sent'];

/**
 * The primary action of a candidate's header as their stage asks for it: «Contratar» once they accepted, «Ver oferta» while
 * it waits for its answer, «Ver expediente de ingreso» once hired; null keeps «Agendar entrevista» and «Mover a…».
 */
export function profileLead(state: {
    offer: ProfileOffer | null;
    hire: boolean;
    onboardingUrl: string | null;
    /** Whether the person may open «Ofertas»; without it «Ver oferta» leads nowhere and the usual actions stay. */
    seesOffers?: boolean;
}): ProfileLead | null {
    if (state.onboardingUrl !== null) {
        return 'onboarding';
    }

    if (state.hire) {
        return 'hire';
    }

    return state.seesOffers !== false &&
        state.offer !== null &&
        IN_PLAY.includes(state.offer.status)
        ? 'offer'
        : null;
}
