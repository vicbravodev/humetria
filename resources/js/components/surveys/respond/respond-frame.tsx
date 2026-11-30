import { Lock, UserRound } from 'lucide-react';
import type { ReactNode } from 'react';
import PublicFrame from '@/components/public-frame';
import type { SealSurface } from '@/lib/seal';
import type { SurveyMode } from '@/lib/survey-definition';
import { cn } from '@/lib/utils';

/**
 * The frame of a survey the person answers (PublicFrame, board Contestar): whose company asks and, in place of
 * «Confidencial», whether it keeps their name. A screen of state is `centered` in the free space. It never reloads by
 * itself: a half answered survey lives only in memory. On a tablet in modo tableta (`kiosk`, the survey's title) it says
 * so, takes the wider screen and tells how to get back to the panel (board Tableta). The seal links to the landing only
 * once the survey was answered (`seal`); in the middle of it, and on the tablet, it is the image alone.
 */
export default function RespondFrame({
    company,
    mode,
    actions,
    centered = false,
    kiosk,
    seal,
    children,
}: {
    company: string;
    mode: SurveyMode;
    actions?: ReactNode;
    centered?: boolean;
    kiosk?: string | undefined;
    seal?: SealSurface | undefined;
    children: ReactNode;
}) {
    const Icon = mode === 'anonymous' ? Lock : UserRound;

    return (
        <PublicFrame
            company={company}
            centered={centered}
            actions={actions}
            seal={seal}
            aside={
                <div className="flex min-w-0 items-center gap-3">
                    {kiosk !== undefined && (
                        <p className="hidden min-w-0 truncate text-base text-muted-foreground sm:block">
                            Modo tableta · {kiosk}
                        </p>
                    )}
                    <p className="flex shrink-0 items-center gap-1.5 text-base font-medium text-primary">
                        <Icon aria-hidden="true" className="size-4" />
                        {mode === 'anonymous' ? 'Anónima' : 'Con su nombre'}
                    </p>
                </div>
            }
        >
            <div
                className={cn(
                    'flex w-full min-w-0 flex-col gap-6',
                    kiosk === undefined ? 'max-w-[640px]' : 'max-w-[960px]',
                    centered && 'items-center text-center',
                )}
            >
                {children}
                {kiosk !== undefined && (
                    <p className="text-center text-sm text-muted-foreground">
                        Para volver al panel, inicie sesión otra vez.
                    </p>
                )}
            </div>
        </PublicFrame>
    );
}
