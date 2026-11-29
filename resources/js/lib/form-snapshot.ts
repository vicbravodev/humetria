/**
 * What a form would send, as one comparable string: two snapshots differ when any value differs, a hidden one included
 * (a Combobox or a DatePicker set theirs without an input event). A file reads by its name, size and type.
 */
export function formSnapshot(data: FormData): string {
    return JSON.stringify(
        [...data.entries()].map(([name, value]) => [
            name,
            typeof value === 'string'
                ? value
                : `${value.name}:${value.size}:${value.type}`,
        ]),
    );
}
