/**
 * The five things a company does for its registro: its centers, schedules, phones and policy, before its people can mark,
 * and the CURP of each person, which the registro handed to the authority names them by.
 */
export type SetupStep = {
    key: 'centers' | 'schedules' | 'devices' | 'policy' | 'identity';
    title: string;
    done: number;
    total: number;
    complete: boolean;
    text: string;
    /** The button's label; null once the step is complete. */
    action: string | null;
    /** The date the step is asked for, while it is pending and has one: only the CURP. */
    due: string | null;
    /** Where the button goes: a page of the registro (a center, by id), «Accesos» or «Empleados». */
    target:
        | { page: 'center'; id: string }
        | { page: 'schedules' | 'access' | 'policy' | 'employees' };
};

/** «Ana», «Ana y Bob», «Ana, Bob y Carla». */
export function joinNames(names: readonly string[]): string {
    const last = names.at(-1);

    if (last === undefined) {
        return '';
    }

    return names.length === 1
        ? last
        : `${names.slice(0, -1).join(', ')} y ${last}`;
}

/** The singular or the plural, by the count. */
export const plural = (count: number, one: string, many: string): string =>
    count === 1 ? one : many;
