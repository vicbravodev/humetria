/**
 * The buttons of Marcar. What may come next is the server's to say (MarkType::allowedAfter, sent as `next` with the page
 * and after every mark): here it is only named and ordered, so the sequence is written in one place.
 */

export type MarkType = 'start' | 'break_start' | 'break_end' | 'end';

export type Step = { type: MarkType; label: string };

const ACTIONS: Record<MarkType, string> = {
    start: 'Marcar entrada',
    break_start: 'Salir a comer',
    break_end: 'Regresar de comer',
    end: 'Marcar salida',
};

const NAMES: Record<MarkType, string> = {
    start: 'Entrada',
    break_start: 'Salida a comer',
    break_end: 'Regreso de comer',
    end: 'Salida',
};

const TYPES: readonly MarkType[] = ['start', 'break_start', 'break_end', 'end'];

export function isMarkType(value: unknown): value is MarkType {
    return TYPES.some((type) => type === value);
}

/** The big button (the first step the server offers) and the others, smaller. */
export function nextSteps(next: readonly string[]): {
    primary: Step | null;
    others: Step[];
} {
    const steps = next
        .filter(isMarkType)
        .map((type) => ({ type, label: ACTIONS[type] }));

    return { primary: steps[0] ?? null, others: steps.slice(1) };
}

/** A mark of the day, by name. */
export function markName(type: string): string {
    return isMarkType(type) ? NAMES[type] : 'Marca';
}

/**
 * The step to mark for one tapped: itself when it proceeds, or else the first one the server offers, so no signature is
 * spent on a step that would be refused; the one tapped when the server offered none.
 */
export function stepThatProceeds(
    tapped: MarkType,
    next: readonly string[],
): MarkType {
    return next.includes(tapped) ? tapped : (next.find(isMarkType) ?? tapped);
}

/** What goes first, when the step tapped does not proceed: «Primero marque su entrada.» */
export function firstStepNotice(next: readonly string[]): string {
    const first = next.find(isMarkType);

    return first === undefined
        ? 'Ese paso no corresponde ahora.'
        : `Primero marque su ${NAMES[first].toLowerCase()}.`;
}

/** What the step rests on (MarkController's `today`): a break since the start, more than 60 minutes left (null: no schedule), a return. */
export type StepDay = {
    next: readonly string[];
    hadBreak: boolean;
    early: boolean | null;
    returning: boolean;
};

/** The big button, the others, and the steps that ask «¿Seguro?» before the key (spec 4). */
export type SuggestedSteps = {
    primary: Step | null;
    others: Step[];
    confirm: MarkType[];
};

const step = (type: MarkType, label: string = ACTIONS[type]): Step => ({
    type,
    label,
});

/** At work: back from a break the end first, before it the meal first unless 60 minutes or fewer are left. */
function working(day: StepDay): SuggestedSteps {
    if (day.hadBreak) {
        return {
            primary: step('end'),
            others: [step('break_start', 'Otra pausa')],
            confirm: day.early === true ? ['end', 'break_start'] : [],
        };
    }

    return day.early === false
        ? { primary: step('end'), others: [step('break_start')], confirm: [] }
        : {
              primary: step('break_start'),
              others: [step('end')],
              confirm: day.early === true ? ['end'] : [],
          };
}

/**
 * The step that helps now, by the table of spec 4: while working without a break and more than 60 minutes are left, the meal
 * first and the end asks; with 60 or fewer, the end first. From the meal the end always asks. Back from it, the end first and
 * another break, both asking while more than 60 minutes are left. A day ended within the window of a return offers only
 * «Regresé a trabajar». With no schedule (`early` null) there is no margin: after the start the meal, and only the meal's end asks.
 */
export function suggestedSteps(day: StepDay): SuggestedSteps {
    const next = day.next.filter(isMarkType);
    const has = (type: MarkType) => next.includes(type);

    if (has('break_end') && has('end')) {
        return {
            primary: step('break_end'),
            others: [step('end', 'Terminar mi jornada')],
            confirm: ['end'],
        };
    }

    if (has('break_start') && has('end')) {
        return working(day);
    }

    if (day.returning && next.length === 1 && has('start')) {
        return {
            primary: null,
            others: [step('start', 'Regresé a trabajar')],
            confirm: [],
        };
    }

    return { ...nextSteps(next), confirm: [] };
}
