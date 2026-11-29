import CompanyMark from '@/components/company-mark';
import { Lock, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import Logo from '@/components/humetria/logo';
import type { SurveyMode } from '@/lib/survey-definition';
import { cn } from '@/lib/utils';

/**
 * The frame of a survey the person answers (design system: SurveyShell, board Contestar): whose company asks, whether it
 * keeps their name, the actions stuck to the bottom where the thumb is, and Humetría only as the seal at the foot. A screen
 * of state is `centered` in the free space. It never reloads by itself: a half answered survey lives only in memory.
 * On a tablet in modo tableta (`kiosk`, the survey's title) it says so, takes the wider screen and tells how to get back to
 * the panel (board Tableta).
 */
export default function RespondFrame({
    company,
    mode,
    actions,
    centered = false,
    kiosk,
    children,
}: {
    company: string;
    mode: SurveyMode;
    actions?: ReactNode;
    centered?: boolean;
    kiosk?: string | undefined;
    children: ReactNode;
}) {
    const Icon = mode === 'anonymous' ? Lock : UserRound;
    const width = kiosk === undefined ? 'max-w-[640px]' : 'max-w-[960px]';

    return (
        <div className="flex min-h-dvh flex-col bg-background text-lg leading-7">
            <header className="flex h-[60px] shrink-0 items-center justify-between gap-3 border-b bg-card px-4">
                <p className="min-w-0 truncate text-base font-semibold">
                    <CompanyMark name={company} className="h-10" />
                </p>
                {kiosk !== undefined && (
                    <p className="hidden min-w-0 truncate text-base text-muted-foreground sm:block">
                        Modo tableta · {kiosk}
                    </p>
                )}
                <p className="flex shrink-0 items-center gap-1.5 text-base font-medium text-primary">
                    <Icon aria-hidden="true" className="size-4" />
                    {mode === 'anonymous' ? 'Anónima' : 'Con su nombre'}
                </p>
            </header>
            <main
                className={cn(
                    'flex w-full flex-1 justify-center px-4 pt-6 pb-6 md:px-6 md:py-10',
                    centered && 'items-center pb-[12dvh] md:pb-[12dvh]',
                )}
            >
                <div
                    className={cn(
                        'flex w-full min-w-0 flex-col gap-6',
                        width,
                        centered && 'items-center text-center',
                    )}
                >
                    {children}
                </div>
            </main>
            {actions !== undefined && (
                <div className="sticky bottom-0 z-10 border-t bg-background px-4 pt-3 pb-[max(1rem,env(safe-area-inset-bottom))] md:px-6">
                    <div
                        className={cn(
                            'mx-auto flex w-full flex-col gap-2.5',
                            width,
                        )}
                    >
                        {actions}
                    </div>
                </div>
            )}
            <footer className="flex flex-col items-center gap-2 px-4 py-3.5">
                {kiosk !== undefined && (
                    <p className="text-sm text-muted-foreground">
                        Para volver al panel, inicie sesión otra vez.
                    </p>
                )}
                <Logo kind="seal" className="h-4" />
            </footer>
        </div>
    );
}
