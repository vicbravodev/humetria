import { Link } from '@inertiajs/react';
import { Bell, CalendarDays, House, UserRound } from 'lucide-react';
import type { LucideIcon } from 'lucide-react';
import GlideChips from '@/components/humetria/glide-chips';
import { cn } from '@/lib/utils';
import type { PortalLinks } from '@/types';

export type PortalTab = 'home' | 'week' | 'pending' | 'account';

type BarTab = { key: PortalTab; label: string; icon: LucideIcon; href: string };

const TAB =
    'relative flex min-h-14 w-full flex-col items-center justify-center gap-0.5 rounded-full px-1 text-caption whitespace-nowrap transition-colors duration-fast ease-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring';

/** The tabs the bar has: Mi semana only where the company keeps the registro de jornada. */
function tabsOf(links: PortalLinks): BarTab[] {
    const week: BarTab[] =
        links.weekUrl === null
            ? []
            : [
                  {
                      key: 'week',
                      label: 'Mi semana',
                      icon: CalendarDays,
                      href: links.weekUrl,
                  },
              ];

    return [
        { key: 'home', label: 'Inicio', icon: House, href: links.homeUrl },
        ...week,
        {
            key: 'pending',
            label: 'Pendientes',
            icon: Bell,
            href: links.pendingUrl,
        },
        {
            key: 'account',
            label: 'Cuenta',
            icon: UserRound,
            href: links.accountUrl,
        },
    ];
}

/**
 * The tabs of the person's portal (finding 3): Inicio, Mi semana (where the company keeps the registro de jornada), Pendientes
 * and Cuenta, each a page of its own. The frosted pill of RH's phone menu, with the chip on the tab open, and how many things
 * wait on «Pendientes» (no count where the bar does not know the person). Only on the portal's top-level screens, never on a
 * task or on anything anonymous.
 */
export default function PortalTabBar({
    current,
    frame,
}: {
    current: PortalTab;
    frame: { links: PortalLinks; pending?: number };
}) {
    return (
        <nav
            data-slot="worker-tab-bar"
            aria-label="Secciones del portal"
            className="fixed inset-x-3 bottom-(--tab-bar-inset) z-30 mx-auto flex max-w-md gap-1 rounded-full border bg-card/85 p-1 shadow-raised backdrop-blur-xl backdrop-saturate-150 [view-transition-name:tab-bar] print:hidden"
        >
            {tabsOf(frame.links).map((tab) => {
                const here = tab.key === current;
                // How many things wait on «Pendientes»: a badge over its icon; 0 draws nothing.
                const count = tab.key === 'pending' ? (frame.pending ?? 0) : 0;

                return (
                    <div key={tab.key} className="relative flex flex-1">
                        <GlideChips
                            group="portal-tabs"
                            current={here}
                            hovered={false}
                            className="rounded-full"
                        />
                        <Link
                            href={tab.href}
                            aria-current={here ? 'page' : undefined}
                            className={cn(
                                TAB,
                                here
                                    ? 'text-primary-foreground'
                                    : 'text-foreground',
                            )}
                        >
                            <span className="relative flex">
                                <tab.icon aria-hidden className="size-5" />
                                {count > 0 && (
                                    <span
                                        className={cn(
                                            'absolute -top-2 -right-3.5 pill-5 min-w-5 text-center text-caption leading-5 pill-pad-1.5',
                                            here
                                                ? 'bg-primary-foreground text-primary'
                                                : 'bg-primary text-primary-foreground',
                                        )}
                                    >
                                        {count}
                                        <span className="sr-only">
                                            {count === 1
                                                ? ' pendiente'
                                                : ' pendientes'}
                                        </span>
                                    </span>
                                )}
                            </span>
                            {tab.label}
                        </Link>
                    </div>
                );
            })}
        </nav>
    );
}
