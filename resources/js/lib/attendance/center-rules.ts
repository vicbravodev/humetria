import type { CenterRule, OutOfZone } from '@/types';

/** What each rule a center may keep of its own is called (criterio 4.1). */
export const RULE_TITLES: Record<CenterRule['key'], string> = {
    out_of_zone: 'Fuera de zona',
    require_qr_onsite: 'QR al entrar y al salir',
    require_qr_breaks: 'QR en la comida',
};

/** A choice of the rule's menu: the company's, or a value of its own. */
export type RuleChoice = 'inherit' | OutOfZone | 'yes' | 'no';

/** Where the center stands to change its rules: the company lets it, it has zones. In the field its rows are not shown. */
export type RuleContext = { allowed: boolean; zones: number };

/** How a rule reads on the center's page: its state, the value in effect and one sentence about it. */
export type RuleReading = {
    state: 'inherited' | 'own' | 'locked';
    value: string;
    note: string | null;
};

const OUT_OF_ZONE_TEXT: Record<OutOfZone, string> = {
    block: 'Bloquear la marca',
    allow_and_flag: 'Permitir y señalar',
};

export const NOT_ALLOWED =
    'La política de la empresa no deja que los centros la cambien.';

/** A value of the rule as RH reads it: «Bloquear la marca», «Pedir el QR». */
function text(value: OutOfZone | boolean): string {
    if (typeof value === 'string') {
        return OUT_OF_ZONE_TEXT[value];
    }

    return value ? 'Pedir el QR' : 'No pedir el QR';
}

/** «Bloquear la marca» → «bloquear la marca», to go after a colon or in brackets. */
export function lower(phrase: string): string {
    return phrase.charAt(0).toLowerCase() + phrase.slice(1);
}

/** « Guardada sin aplicar: no pedir el QR.» when the center keeps a value the company does not let apply; empty otherwise. */
function unapplied(rule: CenterRule, context: RuleContext): string {
    return context.allowed || rule.own === null
        ? ''
        : ` Guardada sin aplicar: ${lower(text(rule.own))}.`;
}

/**
 * The state of a rule on the center's page: locked for the QR of a center without zones (asked on every mark), or while the
 * company does not let its centers (the company's in effect), saying what it keeps unapplied; otherwise its own, or the
 * company's. In the field none of them applies and the page does not show them.
 */
export function ruleState(rule: CenterRule, context: RuleContext): RuleReading {
    if (rule.key !== 'out_of_zone' && context.zones === 0) {
        return {
            state: 'locked',
            value: 'Pedir el QR',
            note: `Sin zonas, el QR se pide en toda marca: nada más prueba dónde está la persona.${unapplied(rule, context)}`,
        };
    }

    if (!context.allowed) {
        return {
            state: 'locked',
            value: text(rule.company),
            note: `${unapplied(rule, context).trimStart()}${rule.own === null ? '' : ' '}${NOT_ALLOWED}`,
        };
    }

    return rule.own === null
        ? { state: 'inherited', value: text(rule.company), note: null }
        : {
              state: 'own',
              value: text(rule.own),
              note: `La empresa: ${lower(text(rule.company))}.`,
          };
}

/** The menu of a rule: the company's value first, then each value of its own. */
export function ruleChoices(
    rule: CenterRule,
): { value: RuleChoice; label: string }[] {
    const inherit: { value: RuleChoice; label: string } = {
        value: 'inherit',
        label: 'Como la empresa',
    };

    if (rule.key === 'out_of_zone') {
        return [
            inherit,
            { value: 'block', label: OUT_OF_ZONE_TEXT.block },
            { value: 'allow_and_flag', label: OUT_OF_ZONE_TEXT.allow_and_flag },
        ];
    }

    return [
        inherit,
        { value: 'yes', label: 'Pedir el QR' },
        { value: 'no', label: 'No pedir el QR' },
    ];
}

/** Whether a value of the menu is one of the rule's choices. */
export function isRuleChoice(
    rule: CenterRule,
    value: string,
): value is RuleChoice {
    return ruleChoices(rule).some((choice) => choice.value === value);
}

/** The choice the rule holds now. */
export function ruleChoiceOf(rule: CenterRule): RuleChoice {
    if (rule.own === null) {
        return 'inherit';
    }

    if (typeof rule.own === 'string') {
        return rule.own;
    }

    return rule.own ? 'yes' : 'no';
}

/** The value a choice gives the rule, null to inherit. */
function ownOf(
    rule: CenterRule,
    choice: RuleChoice,
): OutOfZone | boolean | null {
    if (choice === 'inherit') {
        return null;
    }

    if (rule.key === 'out_of_zone') {
        return choice === 'allow_and_flag' ? 'allow_and_flag' : 'block';
    }

    return choice === 'yes';
}

/** A value as the form sends it: empty to inherit, «1» or «0» for a yes or a no. */
function field(value: OutOfZone | boolean | null): string {
    if (value === null) {
        return '';
    }

    if (typeof value === 'string') {
        return value;
    }

    return value ? '1' : '0';
}

/** The three rules as the form sends them, with `key` changed to `choice`. */
export function rulesWith(
    items: CenterRule[],
    key: CenterRule['key'],
    choice: RuleChoice,
): Record<CenterRule['key'], string> {
    const sent: Record<CenterRule['key'], string> = {
        out_of_zone: '',
        require_qr_onsite: '',
        require_qr_breaks: '',
    };

    for (const rule of items) {
        sent[rule.key] = field(
            rule.key === key ? ownOf(rule, choice) : rule.own,
        );
    }

    return sent;
}

/** The rules of zone and QR as they are, for a change of another rule; empty in the field, where the server keeps them. */
export function placeRulesSent(
    items: CenterRule[],
    inField: boolean,
): Record<CenterRule['key'], string> {
    const sent: Record<CenterRule['key'], string> = {
        out_of_zone: '',
        require_qr_onsite: '',
        require_qr_breaks: '',
    };

    for (const rule of inField ? [] : items) {
        sent[rule.key] = field(rule.own);
    }

    return sent;
}

/**
 * Whether choosing `choice` loosens the rule in effect (criterio 4.2): from blocking to allowing out of zone, or no longer
 * asking a QR; going back to a looser company's rule too. Loosening asks for a reason; the server decides it again.
 */
export function loosens(rule: CenterRule, choice: RuleChoice): boolean {
    const before = rule.own ?? rule.company;
    const after = ownOf(rule, choice) ?? rule.company;

    return typeof before === 'string'
        ? before === 'block' && after === 'allow_and_flag'
        : before === true && after === false;
}

/** The policy page's line on the centers' own rules: how many keep some, whether they apply, and who moves the permission. */
export function centerRulesLine(rules: {
    allowed: boolean;
    canChange: boolean;
    centers: number;
}): string {
    const who = rules.canChange ? '' : ' Solo el dueño lo cambia.';

    if (rules.centers === 0) {
        return `Ningún centro tiene reglas propias.${who}`;
    }

    const many =
        rules.centers === 1
            ? '1 centro tiene'
            : `${rules.centers} centros tienen`;

    return rules.allowed
        ? `${many} reglas propias.${who}`
        : `${many} reglas propias guardadas que no se aplican: marcan con esta política.${who}`;
}
