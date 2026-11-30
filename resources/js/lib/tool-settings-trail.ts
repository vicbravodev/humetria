import { navSections } from '@/lib/nav-sections';
import { settingsEntry, type SettingsTool } from '@/lib/settings-tools';
import { toPath } from '@/lib/utils';
import type { BreadcrumbItem, NavTenant } from '@/types';

/**
 * The trail of a tool's «Ajustes»: «{Herramienta} › Ajustes», the tool linking to where its menu entry opens. The entry is
 * the one whose submenu holds that tool's «Ajustes», so renaming a tool never loses the link.
 */
export const toolSettingsTrail = (
    tenant: NavTenant,
    tool: SettingsTool,
): BreadcrumbItem[] => {
    const ajustes = settingsEntry(tenant, tool.key).map(({ href }) =>
        toPath(href),
    );
    const entry = navSections({ tenant, isStaff: false })
        .flatMap((section) => section.items)
        .find((item) =>
            (item.children ?? []).some((child) =>
                ajustes.includes(toPath(child.href)),
            ),
        );

    return [
        entry === undefined
            ? { title: tool.name }
            : { title: tool.name, href: entry.href },
        { title: 'Ajustes' },
    ];
};
