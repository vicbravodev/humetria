import { NOT_ALLOWED, lower } from '@/lib/attendance/center-rules';
import type { RuleReading } from '@/lib/attendance/center-rules';
import { POLICY_NUMBERS, latenessFrom } from '@/lib/attendance/policy-numbers';
import type { TimeRule } from '@/types';

/** What each rule of time a center may keep of its own is called (criterio 4.1). */
export const TIME_RULE_TITLES: Record<TimeRule['key'], string> = {
    late_tolerance_minutes: 'Tolerancia de retardo',
    overtime_requires_authorization: 'Autorización de horas extra',
    internal_overtime_cap_hours: 'Tope interno de horas extra',
};

/** What loosening each one changes, for the reason's dialog. */
export const TIME_RULE_EFFECTS: Record<TimeRule['key'], string> = {
    late_tolerance_minutes: 'Más llegadas contarán a tiempo.',
    overtime_requires_authorization:
        'Los días con extra de este centro ya no esperarán una decisión.',
    internal_overtime_cap_hours:
        'El aviso del tope interno saldrá más tarde o ya no saldrá.',
};

type Choice = { value: string; label: string };

const INHERIT: Choice = { value: 'inherit', label: 'Como la empresa' };

/** A value of the rule as RH reads it: «15 min», «Se exige», «6 h a la semana», «Sin tope» (a cap null or 0). */
function text(rule: TimeRule, value: number | boolean | null): string {
    if (rule.key === 'overtime_requires_authorization') {
        return value === true ? 'Se exige' : 'No se exige';
    }

    if (rule.key === 'late_tolerance_minutes') {
        return `${Number(value)} min`;
    }

    return value === null || value === 0
        ? 'Sin tope'
        : `${Number(value)} h a la semana`;
}

/** The value in effect as the row shows it: the tolerance says the minute from which a start is late. */
function shown(rule: TimeRule, value: number | boolean | null): string {
    return rule.key === 'late_tolerance_minutes'
        ? `${text(rule, value)} · retardo a partir del minuto ${latenessFrom(Number(value))}`
        : text(rule, value);
}

/**
 * The state of a rule of time on the center's page: locked to the company's while the company does not let its centers,
 * saying what it keeps unapplied; otherwise its own, or the company's. It applies also in the field and without zones.
 */
export function timeRuleState(rule: TimeRule, allowed: boolean): RuleReading {
    if (!allowed) {
        const kept =
            rule.own === null
                ? ''
                : `Guardada sin aplicar: ${lower(text(rule, rule.own))}. `;

        return {
            state: 'locked',
            value: shown(rule, rule.company),
            note: `${kept}${NOT_ALLOWED}`,
        };
    }

    return rule.own === null
        ? { state: 'inherited', value: shown(rule, rule.company), note: null }
        : {
              state: 'own',
              value: shown(rule, rule.own),
              note: `La empresa: ${lower(text(rule, rule.company))}.`,
          };
}

/** From `from` to `to` by `step`. */
function range(from: number, to: number, step: number): number[] {
    return Array.from(
        { length: Math.floor((to - from) / step) + 1 },
        (_, index) => from + index * step,
    );
}

/**
 * The menu of a rule of time: the company's first, then the tolerance by 5 minutes up to 120 (and one of its own off the
 * step), the authorization asked or not, or the cap from 1 h to the legal one of the year, or none.
 */
export function timeRuleChoices(rule: TimeRule, legalCap: number): Choice[] {
    if (rule.key === 'overtime_requires_authorization') {
        return [
            INHERIT,
            { value: 'yes', label: 'Se exige' },
            { value: 'no', label: 'No se exige' },
        ];
    }

    if (rule.key === 'internal_overtime_cap_hours') {
        return [
            INHERIT,
            ...range(1, legalCap, 1).map((hours) => ({
                value: String(hours),
                label: `${hours} h`,
            })),
            { value: 'none', label: 'Sin tope' },
        ];
    }

    const { min, max, step } = POLICY_NUMBERS.lateToleranceMinutes;
    const minutes = range(min, max, step);

    if (rule.own !== null && !minutes.includes(rule.own)) {
        minutes.push(rule.own);
        minutes.sort((a, b) => a - b);
    }

    return [
        INHERIT,
        ...minutes.map((value) => ({
            value: String(value),
            label: `${value} min`,
        })),
    ];
}

/** The choice the rule holds now. */
export function timeRuleChoiceOf(rule: TimeRule): string {
    if (rule.own === null) {
        return 'inherit';
    }

    if (typeof rule.own === 'boolean') {
        return rule.own ? 'yes' : 'no';
    }

    return rule.key === 'internal_overtime_cap_hours' && rule.own === 0
        ? 'none'
        : String(rule.own);
}

/** The value a choice gives the rule, null to inherit; a cap of none is 0. */
function ownOf(rule: TimeRule, choice: string): number | boolean | null {
    if (choice === 'inherit') {
        return null;
    }

    if (rule.key === 'overtime_requires_authorization') {
        return choice === 'yes';
    }

    return choice === 'none' ? 0 : Number(choice);
}

/** A choice as RH reads it, for the reason's dialog: «20 min», «Sin tope», «Como la empresa». */
export function timeChoiceText(rule: TimeRule, choice: string): string {
    const own = ownOf(rule, choice);

    return own === null ? INHERIT.label : text(rule, own);
}

/** A value as the form sends it: empty to inherit, «1» or «0» for a yes or a no, the number otherwise. */
function field(value: number | boolean | null): string {
    if (value === null) {
        return '';
    }

    if (typeof value === 'boolean') {
        return value ? '1' : '0';
    }

    return String(value);
}

/** The three rules of time as the form sends them, with `key` changed to `choice`. */
export function timeRulesWith(
    items: TimeRule[],
    key: TimeRule['key'],
    choice: string,
): Record<TimeRule['key'], string> {
    const sent: Record<TimeRule['key'], string> = {
        late_tolerance_minutes: '',
        overtime_requires_authorization: '',
        internal_overtime_cap_hours: '',
    };

    for (const rule of items) {
        sent[rule.key] = field(
            rule.key === key ? ownOf(rule, choice) : rule.own,
        );
    }

    return sent;
}

/** How loose a value in effect is, to compare two: more tolerance, no authorization, a higher cap or none are looser. */
function looseness(rule: TimeRule, value: number | boolean | null): number {
    if (typeof value === 'boolean') {
        return value ? 0 : 1;
    }

    if (rule.key === 'internal_overtime_cap_hours' && !value) {
        return Number.POSITIVE_INFINITY;
    }

    return Number(value);
}

/**
 * Whether choosing `choice` loosens the rule in effect (criterio 4.2): a higher tolerance, no longer asking the
 * authorization, a higher cap or none; going back to a looser company's rule too. Loosening asks for a reason; the server
 * decides it again.
 */
export function loosensTime(rule: TimeRule, choice: string): boolean {
    const before = rule.own ?? rule.company;
    const after = ownOf(rule, choice) ?? rule.company;

    return looseness(rule, after) > looseness(rule, before);
}
