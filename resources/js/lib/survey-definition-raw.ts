/**
 * Reads the untrusted pieces of a survey definition the way App\Modules\Surveys\Support\Definition\Raw does (the same
 * trim, the same messages): keep both in step.
 */
export const MALFORMED = 'Formato no válido.';
export const EMPTY_TEXT = 'Escribe el texto.';
export const REPEATED_KEY = 'La llave está repetida.';
export const INVALID_KEY = 'La llave no es válida.';
/** The value an «Otra» answer stores (AnswerSheet::OTHER): no option or row may be called that. */
export const RESERVED_TEXT = '__other__';

/** Errors by field path; setting a path again replaces its message, like the PHP array. */
export type Issues = Map<string, string>;

/** What PHP's trim() removes: space, tab, newline, carriage return, NUL and vertical tab. */
const PHP_TRIMMED = new Set([' ', '\t', '\n', '\r', '\0', '\v']);

/** An object, or an empty array: PHP cannot tell `[]` from `{}`. */
export function record(value: unknown): Record<string, unknown> | null {
    if (Array.isArray(value)) {
        return value.length === 0 ? {} : null;
    }

    return typeof value === 'object' && value !== null
        ? Object.fromEntries(Object.entries(value))
        : null;
}

/** An array, or an empty object: PHP cannot tell `{}` from `[]`. */
export function list(value: unknown): unknown[] | null {
    if (Array.isArray(value)) {
        return value;
    }
    const asRecord = record(value);

    return asRecord !== null && Object.keys(asRecord).length === 0 ? [] : null;
}

/** The text without what PHP's trim() removes around it, or null when it is not a string. */
export function trimmed(value: unknown): string | null {
    if (typeof value !== 'string') {
        return null;
    }
    let start = 0;
    let end = value.length;
    while (start < end && PHP_TRIMMED.has(value.charAt(start))) {
        start++;
    }
    while (end > start && PHP_TRIMMED.has(value.charAt(end - 1))) {
        end--;
    }

    return value.slice(start, end);
}

/** The trimmed text, or null when it is not a string or nothing is left. */
export function text(value: unknown): string | null {
    const result = trimmed(value);

    return result === null || result === '' ? null : result;
}

/** Whether the value is a key: its prefix and 8 characters in [a-z0-9]. */
export function isKey(value: unknown, prefix: string): value is string {
    return (
        typeof value === 'string' &&
        new RegExp(`^${prefix}_[a-z0-9]{8}$`).test(value)
    );
}

export type TextLimits = {
    min: number;
    max: number;
    countMessage: string;
    repeatedMessage: string;
};

/** A list of min to max texts, none repeated (ignoring case and the spaces around). */
export function distinctTexts(
    value: unknown,
    path: string,
    context: { limits: TextLimits; issues: Issues },
): string[] {
    const { limits, issues } = context;
    const items = list(value);
    if (
        items === null ||
        items.length < limits.min ||
        items.length > limits.max
    ) {
        issues.set(path, limits.countMessage);

        return [];
    }

    const texts: string[] = [];
    items.forEach((item, index) => {
        const each = text(item);
        if (each === null) {
            issues.set(`${path}.${index}`, EMPTY_TEXT);
        } else {
            texts.push(each);
        }
    });
    if (texts.includes(RESERVED_TEXT)) {
        issues.set(
            path,
            `El texto «${RESERVED_TEXT}» está reservado: usa otro.`,
        );
    }
    if (
        new Set(texts.map((each) => each.toLowerCase())).size !== texts.length
    ) {
        issues.set(path, limits.repeatedMessage);
    }

    return texts;
}
