import { describe, expect, it } from 'vitest';
import { HUMETRIA_ICONS, applyIconLinks, iconLinksOf } from '@/lib/brand-icons';
import type { IconLink } from '@/lib/brand-icons';

type Link = {
    attributes: Record<string, string>;
    getAttribute(name: string): string | null;
    setAttribute(name: string, value: string): void;
    remove(): void;
};

/** A head with its icon links: just enough document for the swap. */
function fakeDocument(existing: IconLink[]) {
    const head: Link[] = [];
    const make = (attributes: Record<string, string>): Link => {
        const node: Link = {
            attributes,
            getAttribute: (name) => node.attributes[name] ?? null,
            setAttribute: (name, value) => {
                node.attributes[name] = value;
            },
            remove: () => head.splice(head.indexOf(node), 1),
        };

        return node;
    };
    head.push(...existing.map((link) => make({ ...link })));

    return {
        head,
        document: {
            querySelectorAll: () => [...head],
            createElement: (): Link => make({}),
            head: { append: (link: Link) => head.push(link) },
        },
    };
}

const acme = {
    any192: '/storage/icons/t/a/any-192.png',
    any512: '/storage/icons/t/a/any-512.png',
    maskable512: '/storage/icons/t/a/maskable-512.png',
    apple180: '/storage/icons/t/a/apple-180.png',
    favicon32: '/storage/icons/t/a/favicon-32.png',
    favicon48: '/storage/icons/t/a/favicon-48.png',
};
const acmeLinks: IconLink[] = [
    { rel: 'icon', href: acme.favicon32, sizes: '32x32', type: 'image/png' },
    { rel: 'icon', href: acme.favicon48, sizes: '48x48', type: 'image/png' },
    { rel: 'apple-touch-icon', href: acme.apple180 },
];
const hrefs = (links: IconLink[]) =>
    links.map(({ rel, href }) => `${rel} ${href}`);
const written = (head: Link[]) => head.map((link) => link.attributes);

describe('iconLinksOf', () => {
    it("gives the company's favicons and apple icon on its pages, the same set the server paints", () => {
        expect(iconLinksOf({ brand: { appIcon: acme } })).toEqual(acmeLinks);
    });

    it("gives Humetría's outside a company, and in a company with no icon", () => {
        expect(iconLinksOf({ brand: null })).toEqual(HUMETRIA_ICONS);
        expect(iconLinksOf({ brand: { appIcon: null } })).toEqual(
            HUMETRIA_ICONS,
        );
        expect(iconLinksOf({})).toEqual(HUMETRIA_ICONS);
        expect(iconLinksOf(null)).toEqual(HUMETRIA_ICONS);
        expect(hrefs(HUMETRIA_ICONS)).toEqual([
            'icon /favicon.ico',
            'icon /favicon.svg',
            'icon /favicon-32.png',
            'apple-touch-icon /apple-touch-icon-180.png',
        ]);
    });
});

describe('applyIconLinks', () => {
    it("swaps Humetría's icons for the company's when the visit arrives in it", () => {
        const { head, document } = fakeDocument(HUMETRIA_ICONS);

        applyIconLinks(document, acmeLinks);

        expect(written(head)).toEqual(acmeLinks);
    });

    it("gives Humetría's back when the visit leaves the company", () => {
        const { head, document } = fakeDocument(acmeLinks);

        applyIconLinks(document, HUMETRIA_ICONS);

        expect(written(head)).toEqual(HUMETRIA_ICONS);
    });

    it('leaves the links alone when they already are the ones of the page (no flicker of the tab)', () => {
        const { head, document } = fakeDocument(acmeLinks);
        const before = [...head];

        applyIconLinks(document, acmeLinks);

        expect(head).toEqual(before);
        expect(head[0]).toBe(before[0]);
    });
});
