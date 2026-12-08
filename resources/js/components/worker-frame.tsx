import type { LucideIcon } from 'lucide-react';
import type { ReactNode } from 'react';
import PersonFrame from '@/components/person-frame';
import { cn } from '@/lib/utils';

/**
 * The frame of the person's own pages (enter, start, a link, a key, Marcar): their company alone in the header (its logo and
 * name, as the canvas draws it), the actions at the foot.
 * A screen that collects something (the Ley Silla questions, a seat report) says who sees it with `privacy`: in the
 * header beside the company, or, on a task screen whose header carries «Atrás», over its content at 16 px.
 */
export default function WorkerFrame({
    company,
    actions,
    centered = false,
    back,
    bar,
    privacy,
    children,
}: {
    company: string;
    actions?: ReactNode;
    /** A screen of state: centered in the free space (see `PersonFrame`). */
    centered?: boolean;
    back?: string | undefined;
    bar?: ReactNode;
    /** Who sees what this screen collects: «Solo RH y la Comisión», «Anónimo». */
    privacy?: { icon: LucideIcon; label: string };
    children: ReactNode;
}) {
    return (
        <PersonFrame
            company={company}
            area={privacy}
            actions={actions}
            centered={centered}
            back={back}
            bar={bar}
            // A screen that collects what the person answers keeps the seal an image: nobody is taken out of it.
            seal={privacy === undefined ? 'portal' : undefined}
        >
            <div
                className={cn(
                    'flex w-full max-w-md min-w-0 flex-col gap-5 print:max-w-none',
                    centered && 'items-center text-center',
                )}
            >
                {privacy !== undefined && back !== undefined && (
                    <p
                        data-test="portal-privacy"
                        className="flex items-center gap-1.5 self-start text-base font-medium text-primary"
                    >
                        <privacy.icon aria-hidden className="size-4" />
                        {privacy.label}
                    </p>
                )}
                {children}
            </div>
        </PersonFrame>
    );
}
