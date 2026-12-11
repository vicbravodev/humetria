import type { ReactNode } from 'react';
import PageTabs from '@/components/humetria/page-tabs';
import { usePageTabs } from '@/hooks/use-page-tabs';
import type { PageFact } from '@/types';

/**
 * The top of every panel page (pantallas: Panel, Eval-Activa, Empleados): an optional caption, the title with its
 * state, then one sentence that says where things stand or a row of facts with icons; its actions go at the right,
 * the primary one last. On one of the pages of a menu entry (Asistencia · Centros) the title is the entry, the tabs of
 * its pages go under it and say which one this is, and the caption goes: the trail already names the group.
 */
export default function PageHeader({
    caption,
    title,
    status,
    description,
    facts,
    mono = false,
    standalone = false,
    children,
}: {
    caption?: string;
    title: string;
    status?: ReactNode;
    description?: ReactNode;
    facts?: PageFact[];
    /** A reference (a case, a folio) reads in the monospaced font, as the person wrote it down. */
    mono?: boolean;
    /** A page of its own at the address of an entry's page (the Comisión's queue, at NOM-037's Centros): its title, no tabs. */
    standalone?: boolean;
    children?: ReactNode;
}) {
    const entryTabs = usePageTabs();
    const tabs = standalone ? null : entryTabs;
    const heading = tabs === null ? title : tabs.entry.title;

    return (
        <header className="flex flex-wrap items-end justify-between gap-x-6 gap-y-4">
            <div className="flex min-w-0 flex-col gap-1.5">
                {caption !== undefined && tabs === null && (
                    <p className="text-meta text-muted-foreground">{caption}</p>
                )}
                <div className="flex flex-wrap items-center gap-x-3 gap-y-1">
                    <h1
                        className={
                            mono ? 'font-mono text-h1' : 'text-h1 text-balance'
                        }
                    >
                        {heading}
                    </h1>
                    {status}
                </div>
                {description !== undefined && (
                    <p className="max-w-[620px] text-lead text-pretty text-muted-foreground">
                        {description}
                    </p>
                )}
                {factRow(facts)}
            </div>
            {actionRow(children)}
            {tabs !== null && (
                <PageTabs
                    label={`Páginas de ${tabs.entry.title}`}
                    tabs={tabs.tabs}
                />
            )}
        </header>
    );
}

/** The facts with their icons, under the title; nothing without any. */
function factRow(facts: PageFact[] | undefined) {
    return (
        facts !== undefined &&
        facts.length > 0 && (
            <ul className="flex flex-wrap gap-x-5 gap-y-1 text-meta text-muted-foreground">
                {facts.map(({ icon: Icon, text }) => (
                    <li key={text} className="flex items-center gap-1.5">
                        <Icon aria-hidden className="size-4" />
                        {text}
                    </li>
                ))}
            </ul>
        )
    );
}

/** The actions at the right; `{canManage && …}` hands in false: no actions, no row for them. */
function actionRow(children: ReactNode) {
    return (
        children !== undefined &&
        children !== null &&
        children !== false && (
            // On a phone the actions take a row of their own, so the ones that grow share it or stack whole.
            <div className="flex flex-wrap items-center gap-2 max-sm:w-full print:hidden">
                {children}
            </div>
        )
    );
}
