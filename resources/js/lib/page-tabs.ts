import type { NavSection } from '@/lib/app-navigation';
import { toPath } from '@/lib/utils';
import type { NavItem } from '@/types';

/** One page of a menu entry, as a tab of the header: the one the person is on is lit. */
export type PageTab = {
    title: string;
    href: NavItem['href'];
    active: boolean;
};

/** The tabs a page draws under its header: its entry of the menu, the group it lives in, and the entry's pages. */
export type PageTabs = {
    group: string;
    entry: NavItem;
    tabs: PageTab[];
};

/**
 * The menu has two levels (group › entry): the pages of an entry (Asistencia · Resumen, Centros, Ajustes…) are tabs of the
 * page instead of a third level. A page draws them when it is one of those pages itself; a deeper page (a center's dossier)
 * has a header of its own and a trail back. An entry with a single page the role sees has nothing to switch to.
 */
export const pageTabs = (
    sections: NavSection[],
    path: string,
): PageTabs | null => {
    for (const { label, items } of sections) {
        for (const entry of items) {
            const children = entry.children ?? [];
            const hit = children.findIndex(({ href }) => toPath(href) === path);

            if (children.length >= 2 && hit !== -1) {
                return {
                    group: label,
                    entry,
                    tabs: children.map(({ title, href }, index) => ({
                        title,
                        href,
                        active: index === hit,
                    })),
                };
            }
        }
    }

    return null;
};
