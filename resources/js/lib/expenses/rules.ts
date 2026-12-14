import { centsOf, mxnText } from '@/lib/mxn';
import { formatPesos, rawPesos } from '@/lib/pesos-input';
import { countOf, plural } from '@/lib/plural';
import type { ExpenseSettingData } from '@/types';

/** The rules of Gastos as the form holds them: the numbers as typed. */
export type ExpenseRulesDraft = {
    approval_levels: string;
    threshold: string;
    escalation_business_days: string;
    proof_business_days: string;
    block_open_advances: boolean;
    isr_cap_warnings: boolean;
    /** Whether accounting has a limit to undo a decision (C-29): «Hasta» against «Sin límite». */
    undo_limited: boolean;
    /** The business days of that limit as typed, kept while «Sin límite» is chosen so «Hasta» comes back with them. */
    undo_days: string;
};

/** Sets one rule of the form, with the value of its kind. */
export type ExpenseRulesSetter = <K extends keyof ExpenseRulesDraft>(
    key: K,
    value: ExpenseRulesDraft[K],
) => void;

/** Who approves, in order, from the direct manager up: five levels, and one more above the threshold. */
const LEVELS = [
    'Su jefe',
    'Jefe de su jefe',
    'Tercer nivel',
    'Cuarto nivel',
    'Quinto nivel',
    'Sexto nivel',
];

/** What each setting is called when the save bar says it changed: its label on the screen. */
const NAMES: Record<keyof ExpenseRulesDraft, string> = {
    approval_levels: 'Niveles de aprobación',
    threshold: 'Un nivel más arriba de',
    escalation_business_days: 'Plazo para contestar',
    proof_business_days: 'Plazo para comprobar',
    block_open_advances: 'Un anticipo a la vez',
    isr_cap_warnings: 'Topes de la ley del ISR',
    undo_limited: 'Plazo para deshacer una decisión',
    undo_days: 'Plazo para deshacer una decisión',
};

/** The business days «Hasta» offers when the company had no limit. */
const UNDO_DAYS_OFFERED = '5';

/** The term to undo as the server takes it: the business days with a limit, empty for none. */
function undoDaysSent(rules: ExpenseRulesDraft): string {
    return rules.undo_limited ? rules.undo_days : '';
}

/** A whole number as typed, at least one: what is not one reads as one. */
function whole(typed: string): number {
    return Math.max(1, Number.parseInt(typed, 10) || 1);
}

function chips(levels: number): string[] {
    return [...LEVELS.slice(0, levels), 'Contabilidad'];
}

function days(typed: string): string {
    return countOf(whole(typed), 'día hábil', 'días hábiles');
}

/**
 * The way a request would go with these rules (ApprovalChain): up to the threshold through its levels, above it through
 * one more, accounting last; one way for any amount without a threshold. And the terms, in one sentence.
 */
export function approvalRoutes(rules: ExpenseRulesDraft): {
    routes: { label: string; chips: string[] }[];
    terms: string;
} {
    const threshold = centsOf(rawPesos(rules.threshold));
    const levels = whole(rules.approval_levels);
    const routes =
        threshold === null || threshold <= 0
            ? [
                  {
                      label: 'Cualquier monto',
                      chips: chips(levels),
                  },
              ]
            : [
                  {
                      label: `Hasta ${mxnText(threshold)}`,
                      chips: chips(levels),
                  },
                  {
                      label: `Más de ${mxnText(threshold)}`,
                      chips: chips(levels + 1),
                  },
              ];

    return {
        routes,
        terms: `Si alguien no contesta en ${days(rules.escalation_business_days)}, pasa al siguiente hacia arriba. Un anticipo se comprueba en ${days(rules.proof_business_days)} después del gasto.`,
    };
}

/** What the save bar says: nothing to save, the one setting that changed, or how many did. */
export function rulesChangedText(changed: (keyof ExpenseRulesDraft)[]): string {
    const [only] = changed;

    if (only === undefined) {
        return 'Sin cambios por guardar.';
    }

    return changed.length === 1
        ? `Cambiaste «${NAMES[only]}».`
        : `Cambiaste ${changed.length} ajustes.`;
}

/** A number as typed moved one step, kept inside its range; what is not a number starts from the bottom. */
export function stepWithin(
    typed: string,
    direction: 1 | -1,
    [min, max]: [number, number],
): string {
    const value = Number.parseInt(typed, 10);
    const next = Number.isNaN(value) ? min : value + direction;

    return String(Math.min(max, Math.max(min, next)));
}

/** The unit after a number as typed: singular for one. */
export function unitOf(typed: string, one: string, many: string): string {
    return plural(Number(typed), one, many);
}

/** The rules saved, as the form starts: the numbers as text, no threshold as empty. */
export function rulesDraftOf(setting: ExpenseSettingData): ExpenseRulesDraft {
    return {
        approval_levels: String(setting.approvalLevels),
        threshold: setting.threshold ?? '',
        escalation_business_days: String(setting.escalationBusinessDays),
        proof_business_days: String(setting.proofBusinessDays),
        block_open_advances: setting.blockOpenAdvances,
        isr_cap_warnings: setting.isrCapWarnings,
        undo_limited: setting.undoDays !== null,
        undo_days:
            setting.undoDays === null
                ? UNDO_DAYS_OFFERED
                : String(setting.undoDays),
    };
}

/**
 * The rules that differ from the ones saved, in the order of the form; the term to undo by what would be saved of it, so
 * the days «Hasta» would offer are no change while «Sin límite» is chosen.
 */
export function changedRules(
    draft: ExpenseRulesDraft,
    saved: ExpenseRulesDraft,
): (keyof ExpenseRulesDraft)[] {
    const keys: (keyof ExpenseRulesDraft)[] = [
        'approval_levels',
        'threshold',
        'escalation_business_days',
        'proof_business_days',
        'block_open_advances',
        'isr_cap_warnings',
    ];
    const changed = keys.filter((key) => draft[key] !== saved[key]);

    return undoDaysSent(draft) === undoDaysSent(saved)
        ? changed
        : [...changed, 'undo_days'];
}

/** The threshold as its field shows it: as typed while it has the focus, written as pesos («10,000.00») once left. */
export function thresholdShown(typed: string, focused: boolean): string {
    return focused ? typed : (formatPesos(rawPesos(typed)) ?? typed);
}

/**
 * The rules as the server reads them: the threshold a plain number («10000.00»), never with commas nor its sign; the days
 * to undo only with a limit, empty for «Sin límite».
 */
export function rulesToSend(rules: ExpenseRulesDraft): ExpenseRulesDraft {
    return {
        ...rules,
        threshold: rawPesos(rules.threshold),
        undo_days: undoDaysSent(rules),
    };
}
