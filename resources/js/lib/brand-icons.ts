/** One `<link>` of the page's icons. */
export type IconLink = {
    rel: 'icon' | 'apple-touch-icon';
    href: string;
    sizes?: string;
    type?: string;
};

/** What a `<link>` of the head is to this file: its attributes, read and written as the server wrote them. */
type Node = {
    getAttribute(name: string): string | null;
    setAttribute(name: string, value: string): void;
    remove(): void;
};

type Host<Created extends Node> = {
    querySelectorAll(selector: string): Iterable<Node>;
    createElement(tag: 'link'): Created;
    head: { append(node: Created): void };
};

/** Humetría's own icons (resources/views/partials/icons.blade.php, without a company's). */
export const HUMETRIA_ICONS: IconLink[] = [
    { rel: 'icon', href: '/favicon.ico', sizes: 'any' },
    { rel: 'icon', href: '/favicon.svg', type: 'image/svg+xml' },
    { rel: 'icon', href: '/favicon-32.png', sizes: '32x32', type: 'image/png' },
    { rel: 'apple-touch-icon', href: '/apple-touch-icon-180.png' },
];

const field = (value: unknown, key: string): unknown =>
    typeof value === 'object' && value !== null && key in value
        ? Object.entries(value).find(([name]) => name === key)?.[1]
        : undefined;

/** The icons of a page: its company's app icon (`brand.appIcon`, the same set the server paints) or Humetría's. */
export function iconLinksOf(props: unknown): IconLink[] {
    const icon = field(field(props, 'brand'), 'appIcon');
    const favicon32 = field(icon, 'favicon32');
    const favicon48 = field(icon, 'favicon48');
    const apple = field(icon, 'apple180');

    if (
        typeof favicon32 !== 'string' ||
        typeof favicon48 !== 'string' ||
        typeof apple !== 'string'
    ) {
        return HUMETRIA_ICONS;
    }

    return [
        { rel: 'icon', href: favicon32, sizes: '32x32', type: 'image/png' },
        { rel: 'icon', href: favicon48, sizes: '48x48', type: 'image/png' },
        { rel: 'apple-touch-icon', href: apple },
    ];
}

const key = (links: { rel: string | null; href: string | null }[]): string =>
    links.map(({ rel, href }) => `${rel} ${href}`).join('\n');

/**
 * Puts the icons of the page the visit arrives in, as brand-accent does with the accent: the server paints the first
 * load, and an Inertia visit would leave the tab with the icon of the company before (or of none).
 */
export function applyIconLinks<Created extends Node>(
    host: Host<Created>,
    links: IconLink[],
): void {
    const current = [
        ...host.querySelectorAll(
            'link[rel="icon"], link[rel="apple-touch-icon"]',
        ),
    ];

    const written = current.map((node) => ({
        rel: node.getAttribute('rel'),
        href: node.getAttribute('href'),
    }));

    if (key(written) === key(links)) {
        return;
    }

    current.forEach((node) => node.remove());
    links.forEach((link) => {
        const node = host.createElement('link');
        Object.entries(link).forEach(([name, value]) =>
            node.setAttribute(name, value),
        );
        host.head.append(node);
    });
}
