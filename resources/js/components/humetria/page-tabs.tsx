import { Link } from '@inertiajs/react';
import { m } from 'motion/react';
import { useTabTrack } from '@/hooks/use-tab-track';
import { GLIDE } from '@/lib/motion';
import type { PageTab } from '@/lib/page-tabs';
import { cn } from '@/lib/utils';

/**
 * The pages of one menu entry as tabs under its header (Asistencia · Resumen, Centros, Ajustes): the menu keeps two levels
 * and the entry's pages switch here. Underlined, like SectionTabs, so they read as places and not as the segmented views of
 * a list (CountTabs); the underline glides to the page chosen (`GLIDE`). Each is a link without prefetch, since a page may write «viewed» to the audit log; on a phone the row
 * scrolls sideways and slides the page's own tab into sight. Not printed.
 */
export default function PageTabs({
    label,
    tabs,
}: {
    /** What the tabs switch, for screen readers: «Páginas de Asistencia». */
    label: string;
    tabs: PageTab[];
}) {
    const track = useTabTrack<HTMLElement>(
        tabs.find((tab) => tab.active)?.title,
    );

    return (
        <nav
            ref={track}
            aria-label={label}
            data-slot="page-tabs"
            className="flex w-full [scrollbar-width:none] overflow-x-auto border-b scroll-fade-x print:hidden"
        >
            {tabs.map((tab) => (
                <Link
                    key={tab.title}
                    href={tab.href}
                    aria-current={tab.active ? 'page' : undefined}
                    className={cn(
                        'relative -mb-px flex min-h-11 shrink-0 items-center border-b-2 border-transparent px-3 text-sm whitespace-nowrap transition-[color,scale] duration-fast ease-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring active:scale-[0.97] motion-reduce:active:scale-100',
                        tab.active
                            ? 'font-medium text-foreground'
                            : 'text-muted-foreground hover:text-foreground',
                    )}
                >
                    {tab.title}
                    {tab.active && (
                        <m.span
                            aria-hidden
                            data-chip="page-tab"
                            layoutId={`page-tabs-${label}`}
                            transition={GLIDE}
                            className="absolute inset-x-0 -bottom-0.5 h-0.5 bg-primary"
                        />
                    )}
                </Link>
            ))}
        </nav>
    );
}
