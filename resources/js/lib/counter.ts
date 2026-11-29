import { cn } from '@/lib/utils';

export type CounterTone = 'accent' | 'sidebar' | 'track';

const TONES: Record<CounterTone, string> = {
    // What waits in a row, a submenu or the open tab: primary on accent.
    accent: 'bg-accent text-primary',
    // A folded family sums its tools without competing with the active row.
    sidebar: 'bg-sidebar-accent text-sidebar-foreground',
    // A tab that is not open.
    track: 'bg-track text-muted-foreground',
};

/**
 * The counter beside a name (Sidebar.md, Tabs.md): a 20 px circle that grows with its figure, in caption with tabular
 * figures. Shared by SidebarMenuBadge, NavSubmenu, NavGroup and CountTabs, so none of them copies it (SidebarTest).
 */
export function counterClass(tone: CounterTone, className?: string): string {
    return cn(
        'inline-flex h-5 min-w-5 items-center justify-center rounded-full px-1.5 text-caption tabular-nums',
        TONES[tone],
        className,
    );
}
