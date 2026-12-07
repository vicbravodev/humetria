/** A folio as the server writes it (PrintedDocument::folio): prefix, year and eight characters, `ACT-2026-DF37C600`. */
const FOLIO = '[A-Z]{2,5}-\\d{4}-[0-9A-Z]{8}';

/** A line cut where its folios are, so the page keeps each folio whole on a phone instead of breaking it at a hyphen. */
export function folioParts(line: string): { text: string; folio: boolean }[] {
    const whole = new RegExp(`^${FOLIO}$`);

    return line
        .split(new RegExp(`(${FOLIO})`))
        .filter((text) => text !== '')
        .map((text) => ({ text, folio: whole.test(text) }));
}
