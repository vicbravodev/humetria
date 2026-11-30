import type { DateRange } from '@/lib/date-range';
import type { Option } from '@/lib/option-search';
import type { EntryChannel } from '@/lib/surveys/detail-text';

/** What the form of a new application holds while it is filled in. */
export type NewApplicationState = {
    name: string;
    /** «Personas esperadas», as typed: empty when none. */
    expected: string;
    dates: DateRange;
    entry: EntryChannel;
    /** The value of each field, by its key, as chosen or typed. */
    values: Record<string, string>;
    /** By roster: the whole company, or only the chosen centers and areas. */
    everyone: boolean;
    centers: Option[];
    areas: Option[];
};

/** The errors the server keys where the form has no field: shown above its buttons. */
const WITHOUT_FIELD = ['definition', 'status', 'entry', 'field_values'];

export function initialApplication(today: string): NewApplicationState {
    return {
        name: '',
        expected: '',
        dates: { from: today, to: today },
        entry: 'open_link',
        values: {},
        everyone: true,
        centers: [],
        areas: [],
    };
}

/** What the form sends (StoreApplicationRequest): blank fields left out, an audience only by roster. */
export function applicationPayload(
    state: NewApplicationState,
    launch: boolean,
) {
    const expected = state.expected.trim();
    const values: Record<string, string> = {};

    for (const [key, value] of Object.entries(state.values)) {
        if (value.trim() !== '') {
            values[key] = value.trim();
        }
    }

    return {
        name: state.name,
        entry: state.entry,
        opens_on: state.dates.from,
        closes_on: state.dates.to,
        expected_count: expected === '' ? null : Number(expected),
        field_values: values,
        audience:
            state.entry === 'roster'
                ? {
                      work_center_ids: state.everyone
                          ? []
                          : state.centers.map(({ value }) => value),
                      area_ids: state.everyone
                          ? []
                          : state.areas.map(({ value }) => value),
                  }
                : null,
        launch,
    };
}

/** A roster of «Por centro y área» with none chosen would reach the whole company: it is asked for instead. */
export function audienceProblem(state: NewApplicationState): string | null {
    const none = state.centers.length === 0 && state.areas.length === 0;

    return state.entry === 'roster' && !state.everyone && none
        ? 'Elige al menos un centro o un área.'
        : null;
}

export function addChoice(chosen: Option[], option: Option): Option[] {
    return chosen.some(({ value }) => value === option.value)
        ? chosen
        : [...chosen, option];
}

export function removeChoice(chosen: Option[], value: string): Option[] {
    return chosen.filter((option) => option.value !== value);
}

export function formProblem(
    errors: Partial<Record<string, string>>,
): string | undefined {
    return WITHOUT_FIELD.map((key) => errors[key]).find(
        (message) => message !== undefined,
    );
}

/** The count the audience route answers (`{people: n}`); null for anything else. */
export function peopleIn(body: unknown): number | null {
    return typeof body === 'object' &&
        body !== null &&
        'people' in body &&
        typeof body.people === 'number'
        ? body.people
        : null;
}

export function peopleLabel(people: number): string {
    return people === 1 ? '1 persona' : `${people} personas`;
}

/** The main button: by roster, how many it invites once that is known. */
export function launchLabel(
    entry: EntryChannel,
    people: number | null,
): string {
    if (entry === 'open_link') {
        return 'Lanzar aplicación';
    }

    return people === null
        ? 'Lanzar e invitar'
        : `Lanzar e invitar a ${peopleLabel(people)}`;
}

/** A draft application as the form opens it again (ApplicationPages::edit). */
export type ApplicationDraft = {
    id: string;
    name: string;
    expected: number | null;
    opensOn: string;
    closesOn: string;
    entry: EntryChannel;
    values: Record<string, string>;
    centers: Option[];
    areas: Option[];
};

export function draftApplication(draft: ApplicationDraft): NewApplicationState {
    return {
        name: draft.name,
        expected: draft.expected === null ? '' : String(draft.expected),
        dates: { from: draft.opensOn, to: draft.closesOn },
        entry: draft.entry,
        values: draft.values,
        everyone: draft.centers.length === 0 && draft.areas.length === 0,
        centers: draft.centers,
        areas: draft.areas,
    };
}
