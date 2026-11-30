import { navSections } from '@/lib/nav-sections';
import type { SettingsTool } from '@/lib/settings-tools';
import type { BreadcrumbItem, NavTenant } from '@/types';

/** The trail of a tool's «Ajustes»: «{Herramienta} › Ajustes», the tool linking to where its menu entry opens. */
export const toolSettingsTrail = (
    tenant: NavTenant,
    tool: SettingsTool,
): BreadcrumbItem[] => {
    const entry = navSections({ tenant, isStaff: false })
        .flatMap((section) => section.items)
        .find((item) => item.title === tool.name);

    return [
        entry === undefined
            ? { title: tool.name }
            : { title: tool.name, href: entry.href },
        { title: 'Ajustes' },
    ];
};
