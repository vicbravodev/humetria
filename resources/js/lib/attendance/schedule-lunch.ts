import type { LunchRule } from '@/types';

/** The longest lunch of a continuous day; more, with the person free to leave, is a discontinuous one (II.1o.T. J/42). */
export const CONTINUOUS_LUNCH_MAXIMUM = 60;

/** The half hour of rest of a continuous day (art. 63), which counts as worked wherever it is taken (2a./J. 84/2007). */
const PAID_HALF_HOUR = 30;

/** The minutes of a lunch that count as worked, as the server counts them (LunchRule). */
export function countedLunch(rule: LunchRule, minutes: number): number {
    switch (rule) {
        case 'continuous':
            return Math.min(minutes, PAID_HALF_HOUR);
        case 'on_site':
            return minutes;
        case 'discontinuous':
            return 0;
    }
}

/** Whether the rule fits the lunch: a discontinuous day has more than an hour of it. */
export function lunchRuleAllowed(rule: LunchRule, minutes: number): boolean {
    return rule !== 'discontinuous' || minutes > CONTINUOUS_LUNCH_MAXIMUM;
}

/** What the lunch typed means for the person: how much of it is worked and how much later than their hours they leave. */
export function lunchHint(typed: string, rule: LunchRule): string {
    const minutes = typed.trim() === '' ? Number.NaN : Number(typed);

    if (!Number.isInteger(minutes) || minutes < 0) {
        return 'Opcional. Con ella, la app dice a qué hora sale cada persona.';
    }

    if (minutes === 0) {
        return 'Sin comida: sale al cumplir sus horas.';
    }

    const counted = countedLunch(rule, minutes);
    const later = minutes - counted;
    const leaves =
        later === 0
            ? 'sale al cumplir sus horas.'
            : `sale ${later} min después de cumplir sus horas.`;

    if (counted === minutes) {
        return `Toda la comida cuenta como trabajada; ${leaves}`;
    }

    return counted === 0
        ? `La comida no cuenta como trabajada; ${leaves}`
        : `Cuentan ${counted} min como trabajados; ${leaves}`;
}

const RULE_NAMES: Record<LunchRule, string> = {
    continuous: 'continua',
    on_site: 'sin salir',
    discontinuous: 'discontinua',
};

/** The lunch of a saved schedule in a list: «Comida 60 min, continua»; null when RH set none. */
export function lunchLabel(
    minutes: number | null,
    rule: LunchRule | null,
): string | null {
    if (minutes === null) {
        return null;
    }

    return minutes === 0
        ? 'Sin comida'
        : `Comida ${minutes} min, ${RULE_NAMES[rule ?? 'continuous']}`;
}
