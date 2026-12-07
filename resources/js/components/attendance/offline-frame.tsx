import { Clock } from 'lucide-react';
import type { ReactNode } from 'react';
import Logo from '@/components/humetria/logo';
import { cn } from '@/lib/utils';

/**
 * The frame of the screens of Marcar that can be shown with no network, in the shell of the installed app too: the same bars as
 * `PersonFrame` (the company, what the pages are, the actions stuck to the bottom, Humetría as the seal) but with no Inertia
 * in it, so it works where there is no page of the server. Nothing of a person is in it.
 */
export default function OfflineFrame({
    company,
    actions,
    centered = false,
    children,
}: {
    company: string;
    /** The buttons of the screen, stuck to the bottom: the main one first. */
    actions?: ReactNode;
    /** A screen of state: centered in the free space. */
    centered?: boolean;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-dvh flex-col bg-background text-lg leading-7">
            <header
                data-slot="person-topbar"
                className="sticky top-0 z-20 flex h-[calc(60px+env(safe-area-inset-top))] shrink-0 items-center justify-between gap-3 border-b bg-background pt-[env(safe-area-inset-top)] pr-[max(1rem,env(safe-area-inset-right))] pl-[max(1rem,env(safe-area-inset-left))]"
            >
                <p className="min-w-0 truncate text-base font-semibold">
                    {company}
                </p>
                <p className="flex shrink-0 items-center gap-1.5 text-base font-medium text-primary">
                    <Clock aria-hidden="true" className="size-4" />
                    Registro de jornada
                </p>
            </header>
            <main
                className={cn(
                    'flex w-full flex-1 justify-center px-4 pt-6 pb-6 md:px-6 md:py-10',
                    centered && 'items-center pb-[12dvh] md:pb-[12dvh]',
                )}
            >
                {children}
            </main>
            {actions !== undefined && (
                <div className="sticky bottom-0 z-10 border-t bg-background px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] md:px-6">
                    <div className="mx-auto flex w-full max-w-md flex-col gap-2">
                        {actions}
                    </div>
                </div>
            )}
            <footer className="flex justify-center px-4 pt-3.5 pb-[max(0.875rem,env(safe-area-inset-bottom))]">
                <Logo kind="seal" className="h-4" />
            </footer>
        </div>
    );
}
