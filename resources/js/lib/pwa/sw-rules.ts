/*
 * What the service worker of a company's app decides, as pure functions. It is the only file the worker imports, and it
 * compiles in the page's project and in the worker's, so it uses neither DOM nor WebWorker types: only strings and URL.
 */

/** How long the network gets before the saved shell answers instead. */
export const NETWORK_TIMEOUT_MS = 4_000;

const ASSETS = '/build/assets/';
/** The images of the brand (the «hecho con Humetría» seal at the foot of the pages): kept too, or the shell shows a broken picture. */
const BRAND = '/brand/';
const CACHE_PREFIX = 'humetria-pwa-';

/**
 * The seals the shell draws at its foot («hecho con Humetría», light and dark): images the HTML of the shell does not name
 * (React draws them), so they are kept at install with the rest, not left to a second visit.
 */
export const SHELL_IMAGES = [
    '/brand/humetria-sello-hecho-con-gris.svg',
    '/brand/humetria-sello-hecho-con-blanco.svg',
];

/** The `{slug}` of `/me/{slug}` and of what hangs from it; null for any other address. */
export function workerSlug(pathname: string): string | null {
    return /^\/me\/([^/]+)(?:\/|$)/.exec(pathname)?.[1] ?? null;
}

/** The scope itself or what hangs from it: `/me/acme` is in, `/me/acme-industrial` is not. */
export function inScope(pathname: string, scopePath: string): boolean {
    return pathname === scopePath || pathname.startsWith(`${scopePath}/`);
}

export type Route = 'asset' | 'navigation' | 'pass';

/**
 * What the worker does with a request: `asset` (a file of the build: the cache first), `navigation` (a page of its own
 * company: the network, and the shell only if the network is down) or `pass` (not its business: the browser goes on).
 */
export function routeOf(request: {
    method: string;
    url: string;
    mode: string;
    origin: string;
    scopePath: string;
}): Route {
    const url = new URL(request.url);

    if (request.method !== 'GET' || url.origin !== request.origin) {
        return 'pass';
    }

    if (url.pathname.startsWith(ASSETS) || url.pathname.startsWith(BRAND)) {
        return 'asset';
    }

    return request.mode === 'navigate' &&
        inScope(url.pathname, request.scopePath)
        ? 'navigation'
        : 'pass';
}

/** The shell answers only when there is no network or it took too long: never in front of a 4xx or 5xx. */
export function fallsBackToShell(
    outcome: 'network-error' | 'timeout' | number,
): boolean {
    return typeof outcome === 'string';
}

export function shellUrl(scope: string): string {
    return `${scope}/offline`;
}

/** Humetría's icon: the one a notice wears while the company gave none, or no shell was kept. */
const DEFAULT_ICON = '/app-icon-192.png';

/**
 * The icon a notice wears: the one the shell names (`<meta name="notice-icon">`: the company's own, when it gave one in
 * «Marca»), read from the shell the worker kept at install, never asked of the network when the push arrives. A new icon
 * reaches the notices with the next revision of the worker, like the accent of the shell.
 */
export function noticeIcon(shell: string | undefined): string {
    const tag = shell?.match(/<meta\b[^>]*\bname="notice-icon"[^>]*>/i)?.[0];
    const content =
        tag === undefined ? undefined : /\bcontent="([^"]+)"/i.exec(tag)?.[1];

    return content ?? DEFAULT_ICON;
}

/**
 * What a push shows when it says nothing the app knows (an old push, one that does not decrypt, an unknown kind). iOS revokes a
 * subscription whose push shows nothing, so a push always shows something. Fixed here, never read from the network: the phone
 * may have none when the push arrives. No name in it, not even the platform's: the app on the phone is the company's.
 */
export const NOTICE = {
    title: 'Tiene un aviso nuevo',
    body: 'Abra la app para verlo',
} as const;

/**
 * The text of each kind of push (`PushKind` on the server). The push carries only the kind, encrypted to the phone; the text is fixed
 * here, so nothing of the person, the company, the mark or the decision can reach the lock screen.
 */
const NOTICES = new Map<string, { title: string; body: string }>([
    [
        'mark_reviewed',
        {
            title: 'Registro de jornada',
            body: 'Recursos Humanos revisó una de sus marcas',
        },
    ],
    [
        'correction_resolved',
        {
            title: 'Registro de jornada',
            body: 'Respondieron su solicitud de corrección',
        },
    ],
    [
        'overtime_reviewed',
        {
            title: 'Registro de jornada',
            body: 'Recursos Humanos revisó sus horas extra',
        },
    ],
    [
        'survey_pending',
        { title: 'Encuestas', body: 'Tiene una encuesta pendiente' },
    ],
]);

/** The notice for the data of a push event: the browser has already decrypted it; `NOTICE` when there is none or it is not JSON. */
export function noticeOfPush(data: { json(): unknown } | null | undefined): {
    title: string;
    body: string;
} {
    try {
        return noticeOf(data?.json());
    } catch {
        return NOTICE;
    }
}

/** The notice for a decrypted push body (already parsed); `NOTICE` for anything that is not a known kind. */
export function noticeOf(payload: unknown): { title: string; body: string } {
    const kind =
        typeof payload === 'object' && payload !== null && 'kind' in payload
            ? payload.kind
            : null;

    return (typeof kind === 'string' ? NOTICES.get(kind) : undefined) ?? NOTICE;
}

/**
 * The screen each kind of notice is about, as a path under the scope: the week, where a reviewed mark and an answered correction are
 * seen; the start of the app, which lists the surveys pending.
 */
const NOTICE_SCREENS = new Map<string, string>([
    ['mark_reviewed', '/week'],
    ['correction_resolved', '/week'],
    ['overtime_reviewed', '/week'],
    ['survey_pending', ''],
]);

/**
 * The tag that groups the notices of a kind (a second one replaces the first instead of piling up) and the address a tap on
 * it opens. A payload it does not know groups under `notice` and opens Marcar.
 */
export function noticeTarget(
    payload: unknown,
    scope: string,
): { tag: string; url: string } {
    const kind =
        typeof payload === 'object' && payload !== null && 'kind' in payload
            ? payload.kind
            : null;
    const screen =
        typeof kind === 'string' ? NOTICE_SCREENS.get(kind) : undefined;

    return screen === undefined || typeof kind !== 'string'
        ? { tag: 'notice', url: punchUrl(scope) }
        : { tag: kind, url: `${scope}${screen}` };
}

/** Where the icon opens and where a tap on a notice goes. */
export function punchUrl(scope: string): string {
    return `${scope}/punch`;
}

/** The index of the first open window that is in the company's app (a tap on a notice focuses it); -1 when there is none. */
export function windowInScope(urls: string[], scopePath: string): number {
    return urls.findIndex((url) => inScope(new URL(url).pathname, scopePath));
}

/** The files of the build the shell loads: its module scripts, stylesheets and preloads, from this origin. */
export function shellAssets(html: string, origin: string): string[] {
    const found = [...html.matchAll(/<(script|link)\b[^>]*>/gi)].flatMap(
        ([tag]) => {
            const source = /\b(?:src|href)="([^"]+)"/i.exec(tag)?.[1];
            const wanted =
                /\b(?:type="module"|rel="(?:stylesheet|modulepreload)")/i.test(
                    tag,
                );

            return source !== undefined && wanted ? [source] : [];
        },
    );

    return [
        ...new Set(
            found
                .map((source) => new URL(source, origin))
                .filter(
                    (url) =>
                        url.origin === origin &&
                        url.pathname.startsWith(ASSETS),
                )
                .map((url) => url.pathname),
        ),
    ];
}

export function cacheName(slug: string, revision: string): string {
    return `${CACHE_PREFIX}${slug}-${revision}`;
}

/** The old caches of this company: `acme` never touches those of `acme-industrial` (a revision has no hyphen). */
export function staleCaches(
    keys: string[],
    slug: string,
    revision: string,
): string[] {
    const own = `${CACHE_PREFIX}${slug}-`;

    return keys.filter(
        (key) =>
            key.startsWith(own) &&
            !key.slice(own.length).includes('-') &&
            key !== cacheName(slug, revision),
    );
}
