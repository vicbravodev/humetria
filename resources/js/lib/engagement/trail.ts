import type { BreadcrumbItem } from '@/types';
import { NAV_GROUPS } from '@/lib/nav-groups';

/**
 * The breadcrumbs of a page of Clima or Pulso: their group first («Escucha»), as the sidebar groups them, then the tool (a link
 * when something follows it) and the rest.
 */
export function engagementTrail(
    tool: string,
    toolHref: string,
    ...rest: BreadcrumbItem[]
): BreadcrumbItem[] {
    return [
        { title: NAV_GROUPS.listening },
        rest.length === 0 ? { title: tool } : { title: tool, href: toolHref },
        ...rest,
    ];
}
