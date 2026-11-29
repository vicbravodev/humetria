import { m } from 'motion/react';
import type { ReactNode } from 'react';
import { useActiveSection } from '@/hooks/use-active-section';
import { GLIDE } from '@/lib/motion';
import { cn } from '@/lib/utils';

/**
 * The parts of a long report as tabs that stay on top while it is read (board V4-Comp-Reporte): each jumps to its part, the one
 * being read is underlined (the line glides to the next part as the reader gets there, `GLIDE`), and the actions go at the right. It scrolls sideways on a phone and is not printed.
 */
export default function SectionTabs({
    label,
    sections,
    className,
    children,
}: {
    label: string;
    sections: { id: string; label: string }[];
    className?: string;
    children?: ReactNode;
}) {
    const active = useActiveSection(sections.map((section) => section.id));

    return (
        <div
            className={cn(
                'sticky z-10 flex items-center gap-3 border-b bg-background print:hidden',
                className,
            )}
        >
            <nav
                aria-label={label}
                className="flex min-w-0 flex-1 [scrollbar-width:none] overflow-x-auto"
            >
                {sections.map((section) => (
                    <a
                        key={section.id}
                        href={`#${section.id}`}
                        aria-current={
                            active === section.id ? 'location' : undefined
                        }
                        className={cn(
                            'relative -mb-px flex min-h-11 shrink-0 items-center border-b-2 border-transparent px-3 text-sm whitespace-nowrap transition-[color,scale] duration-fast ease-out focus-visible:outline-2 focus-visible:-outline-offset-2 focus-visible:outline-ring active:scale-[0.97] motion-reduce:active:scale-100',
                            active === section.id
                                ? 'font-medium text-foreground'
                                : 'text-muted-foreground hover:text-foreground',
                        )}
                    >
                        {section.label}
                        {active === section.id && (
                            <m.span
                                aria-hidden
                                data-chip="section"
                                layoutId={`section-tabs-${label}`}
                                transition={GLIDE}
                                className="absolute inset-x-0 -bottom-0.5 h-0.5 bg-primary"
                            />
                        )}
                    </a>
                ))}
            </nav>
            {children !== undefined && (
                <div className="hidden shrink-0 py-1.5 sm:block">
                    {children}
                </div>
            )}
        </div>
    );
}
