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

/** The shares of the plan's quota offered as a cap: half and a quarter, when they are a whole message and differ. */
const shares = (quota: number): number[] =>
    [...new Set([Math.floor(quota / 2), Math.floor(quota / 4)])].filter(
        (share) => share >= 1 && share < quota,
    );

/**
 * The caps the owner picks from: the whole quota of the plan (no cap of its own: the plan's quota already stops it), half,
 * a quarter, or a number of their own. Picked, never typed by default, so no one writes an absurd number by mistake.
 */
export function capOptions(quota: number): { value: string; label: string }[] {
    return [
        { value: 'all', label: `Todo tu cupo · ${count.format(quota)}` },
        ...shares(quota).map((share) => ({
            value: String(share),
            label: count.format(share),
        })),
        { value: 'other', label: 'Otro' },
    ];
}

/** Which option a cap is: none is the whole quota, a share is its own, anything else (or «Otro» picked) is «Otro». */
export function capPick(cap: string, quota: number, other: boolean): string {
    const value = cap.trim();

    if (other) {
        return 'other';
    }

    if (value === '') {
        return 'all';
    }

    return shares(quota).map(String).includes(value) ? value : 'other';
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
