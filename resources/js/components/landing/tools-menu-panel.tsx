import { m } from 'motion/react';
import ToolIcon from '@/components/humetria/tool-icon';
import {
    FAMILIES,
    FAMILY_CLASS,
    familyTools,
} from '@/components/landing/landing-families';
import { EASE_OUT } from '@/components/landing/landing-motion';
import { TOOLS } from '@/components/landing/landing-tools';
import ToolNewBadge from '@/components/landing/tool-new-badge';
import { toolPageUrl } from '@/components/landing/tool-page-links';
import { countWord } from '@/lib/count-word';
import { PUBLIC_LINKS } from '@/lib/public-nav';
import { cn } from '@/lib/utils';
import { home } from '@/routes';
import { workday2027 } from '@/routes/guides';

// Blog and Roadmap are in the header's pill from 1,024 px up; below it the menu button is all the header has room for.
const PAGES = PUBLIC_LINKS.flatMap((link) => link.items ?? []).filter(
    (link) => link.kind === 'page',
);

type Props = {
    /** Under the header word (`true`) or over the page on a phone. */
    floating: boolean;
    /** Floating only: how far right of the trigger's center the panel's center goes (the screen's center). */
    shift: number;
    /** Closes the menu when a link of this very page is chosen. */
    onPick: () => void;
};

/** The tools by family, each to its own page, the section that shows them all and the guide. */
export default function ToolsMenuPanel({ floating, shift, onPick }: Props) {
    return (
        <m.nav
            id="tools-menu"
            aria-label="Herramientas"
            initial={{ opacity: 0, y: -6, scale: 0.98 }}
            animate={{ opacity: 1, y: 0, scale: 1 }}
            exit={{
                opacity: 0,
                y: -4,
                scale: 0.98,
                transition: { duration: 0.15 },
            }}
            transition={{ duration: 0.22, ease: EASE_OUT }}
            style={{ marginLeft: floating ? shift : 0 }}
            className={cn(
                'z-20 grid origin-top gap-5 rounded-3xl border bg-card p-5 text-left shadow-raised',
                floating
                    ? 'absolute top-full left-1/2 mt-3 w-[min(1120px,94vw)] -translate-x-1/2 sm:grid-cols-4'
                    : 'fixed inset-x-4 top-[76px] max-h-[calc(100dvh-96px)] overflow-y-auto',
            )}
        >
            {FAMILIES.map((family) => (
                <div
                    key={family.key}
                    className={cn(
                        'grid content-start gap-1',
                        FAMILY_CLASS[family.key],
                    )}
                >
                    <div className="grid gap-0.5 px-2.5 pb-2">
                        <p className="flex items-center gap-2 text-caption font-semibold text-family">
                            <family.icon aria-hidden className="size-4" />
                            {family.name}
                        </p>
                        <p className="text-caption text-muted-foreground">
                            {family.hint}
                        </p>
                    </div>
                    {familyTools(family).map((tool) => (
                        <a
                            key={tool.key}
                            href={toolPageUrl(tool.key)}
                            className="group grid min-h-11 grid-cols-[40px_minmax(0,1fr)] items-center gap-3 rounded-xl px-2.5 py-2 transition-colors duration-fast ease-out hover:bg-muted"
                        >
                            <span className="grid size-10 place-items-center rounded-xl bg-family-soft text-family transition-transform duration-base ease-out group-hover:scale-105 motion-reduce:transition-none">
                                <ToolIcon tool={tool.key} className="size-5" />
                            </span>
                            <span className="grid gap-0.5">
                                <span className="flex flex-wrap items-center gap-x-1.5 font-semibold">
                                    {tool.name}
                                    {tool.isNew && <ToolNewBadge />}
                                </span>
                                <span className="text-caption text-muted-foreground">
                                    {tool.hint}
                                </span>
                            </span>
                        </a>
                    ))}
                </div>
            ))}
            <div className="flex flex-wrap gap-x-6 gap-y-1 border-t pt-3 sm:col-span-4">
                <a
                    href={`${home().url}#herramientas`}
                    onClick={onPick}
                    data-test="tools-menu-all"
                    className="inline-flex min-h-11 items-center rounded-xl px-2.5 font-semibold text-primary"
                >
                    Ver las {countWord(TOOLS.length)} herramientas
                </a>
                {!floating &&
                    PAGES.map((page) => (
                        <a
                            key={page.id}
                            href={page.path}
                            data-test={`menu-${page.id}`}
                            className="inline-flex min-h-11 items-center rounded-xl px-2.5 font-semibold text-primary"
                        >
                            {page.label}
                        </a>
                    ))}
                <a
                    href={workday2027().url}
                    className="inline-flex min-h-11 items-center rounded-xl px-2.5 font-semibold text-primary"
                >
                    Guía: qué cambia con el registro de jornada en 2027
                </a>
            </div>
        </m.nav>
    );
}
