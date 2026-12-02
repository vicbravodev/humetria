import type { CompanyChannelsPage } from '@/types';

/** What is sent when the form is saved. */
export type ChannelsPayload = {
    mail_enabled: boolean;
    whatsapp_enabled: boolean;
    preferred: 'mail' | 'whatsapp';
    whatsapp_monthly_cap: number | null;
    consent_accepted: boolean;
};

/** What the owner has chosen in the form. */
export type ChannelChoice = {
    mail: boolean;
    whatsapp: boolean;
    preferred: 'mail' | 'whatsapp';
    cap: string;
    accepted: boolean;
};

/** Where the form starts: what the company has now. */
export function initialChoice(page: CompanyChannelsPage): ChannelChoice {
    const mail = page.channels.find((row) => row.channel === 'mail');
    const whatsapp = page.channels.find((row) => row.channel === 'whatsapp');
    const first = page.channels[0]?.channel ?? 'mail';

    return {
        mail: mail?.enabled ?? true,
        whatsapp: whatsapp?.enabled ?? false,
        preferred: first,
        cap:
            whatsapp?.monthlyCap === null || whatsapp === undefined
                ? ''
                : String(whatsapp.monthlyCap),
        accepted: false,
    };
}

/** Whether the owner has to accept the words: WhatsApp is on in the form, and it was off or accepted another version. */
export function needsConsent(
    page: CompanyChannelsPage,
    choice: ChannelChoice,
): boolean {
    const current = page.channels.find((row) => row.channel === 'whatsapp');

    return (
        choice.whatsapp &&
        !(
            current?.enabled === true &&
            current.consentVersion === page.consent.version
        )
    );
}

/**
 * What the page says when WhatsApp is on with words of another version (paused until the owner accepts the current ones),
 * in the approved words; null otherwise, or while WhatsApp is off for the whole platform.
 */
export function whatsAppPausedNotice(page: CompanyChannelsPage): string | null {
    const current = page.channels.find((row) => row.channel === 'whatsapp');
    const paused =
        page.whatsAppAvailable &&
        current?.enabled === true &&
        current.consentVersion !== page.consent.version;

    return paused
        ? 'WhatsApp en pausa: acepta el texto nuevo para volver a escribirle a tu gente por WhatsApp.'
        : null;
}

/** What is sent: explicit yes and no for each channel, a preferred channel that is on, and the cap or nothing. */
export function channelsPayload(choice: ChannelChoice): ChannelsPayload {
    const preferred =
        choice.preferred === 'whatsapp' && !choice.whatsapp
            ? 'mail'
            : choice.preferred;
    const cap = choice.cap.trim();

    return {
        mail_enabled: choice.mail,
        whatsapp_enabled: choice.whatsapp,
        preferred: choice.mail || !choice.whatsapp ? preferred : 'whatsapp',
        whatsapp_monthly_cap:
            choice.whatsapp && cap !== '' ? Number(cap) : null,
        consent_accepted: choice.accepted,
    };
}

const count = new Intl.NumberFormat('es-MX');
const money = new Intl.NumberFormat('es-MX', {
    minimumFractionDigits: 2,
    maximumFractionDigits: 2,
});

/** The most messages a month the owner may set (UpdateCompanyChannelsRequest). */
export const MAX_CAP = 20_000;

/** The ceilings offered above the plan's: twice and five times it, while they fit in a month's most. */
const multiples = (quota: number): number[] =>
    [quota * 2, quota * 5].filter(
        (multiple) => multiple > quota && multiple <= MAX_CAP,
    );

/**
 * The caps the owner picks from: the plan's ceiling (no cap of their own), twice and five times it, or a number of their
 * own. Every accepted message is charged, so a higher cap sends more and costs more. Picked, never typed by default, so
 * no one writes an absurd number by mistake.
 */
export function capOptions(quota: number): { value: string; label: string }[] {
    return [
        { value: 'plan', label: `El de tu plan · ${count.format(quota)}` },
        ...multiples(quota).map((multiple) => ({
            value: String(multiple),
            label: count.format(multiple),
        })),
        { value: 'other', label: 'Otro' },
    ];
}

/** Which option a cap is: none is the plan's, a multiple is its own, anything else (or «Otro» picked) is «Otro». */
export function capPick(cap: string, quota: number, other: boolean): string {
    const value = cap.trim();

    if (other) {
        return 'other';
    }

    if (value === '') {
        return 'plan';
    }

    return multiples(quota).map(String).includes(value) ? value : 'other';
}

/** The most a month can cost by WhatsApp with this many messages at most, before VAT. */
export function capCost(
    messages: number,
    price: { micros: number; currency: string },
): string {
    const total = Math.round((messages * price.micros) / 10_000) / 100;
    const noun = messages === 1 ? 'mensaje' : 'mensajes';

    return `Como máximo ${count.format(messages)} ${noun} al mes: hasta $${money.format(total)} ${price.currency} más IVA.`;
}
