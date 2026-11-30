/** A page of the texts of an open question, as the panel shows it: only the texts, and where the page stands. */
export type TextsPage = {
    texts: string[];
    total: number;
    currentPage: number;
    lastPage: number;
    from: number | null;
    to: number | null;
};

function field(value: unknown, name: string): unknown {
    return typeof value === 'object' && value !== null
        ? Reflect.get(value, name)
        : undefined;
}

function count(value: unknown): number | null {
    return typeof value === 'number' ? value : null;
}

/** What the route of the texts answered, read without trusting it: null for anything that is not a page of texts. */
export function parseTextsPage(body: unknown): TextsPage | null {
    const data = field(body, 'data');
    const total = count(field(body, 'total'));
    const currentPage = count(field(body, 'current_page'));
    const lastPage = count(field(body, 'last_page'));
    if (
        !Array.isArray(data) ||
        total === null ||
        currentPage === null ||
        lastPage === null
    ) {
        return null;
    }

    return {
        texts: data
            .map((text: unknown) => field(text, 'body'))
            .filter((text): text is string => typeof text === 'string'),
        total,
        currentPage,
        lastPage,
        from: count(field(body, 'from')),
        to: count(field(body, 'to')),
    };
}

/** The address of one page of the texts of a question. */
export function textsPageUrl(
    url: string,
    question: string,
    page: number,
): string {
    return `${url}${url.includes('?') ? '&' : '?'}${new URLSearchParams({ question, page: String(page) }).toString()}`;
}
