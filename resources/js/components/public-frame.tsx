import CompanyMark from '@/components/company-mark';
import Seal from '@/components/humetria/seal';
import { ArrowLeft, Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import { Button } from '@/components/ui/button';
import type { SealSurface } from '@/lib/seal';
import { cn } from '@/lib/utils';

/**
 * The frame of the pages opened without an account (design system: PublicFrame, boards Queja*): the surveys, the channel
 * for complaints, a link that does not open. Whose company it is and that it is confidential at the top, Humetría only as
 * the seal at the foot; no menu, no account, nothing that remembers who came.
 *
 * Without `company` there is no header: a page that must name no company. A task carries `onBack` («Atrás») and its
 * `progress` under the header; the `actions` of the screen stick to the bottom, where the thumb is. A screen of state is
 * `centered` in the free space. A page that collects nothing (the page of the people) has nothing to keep confidential:
 * its `aside` takes the place of «Confidencial» («Otro centro», or nothing).
 */
export default function PublicFrame({
    company,
    onBack,
    progress,
    actions,
    centered = false,
    aside,
    seal,
    children,
}: {
    /** The name the mark says while the company has no logo; none on a page that names no company. */
    company?: string;
    /** The way back, in the header: «Atrás». */
    onBack?: () => void;
    /** What sticks under the header: «Paso N de 4» and its bar. */
    progress?: ReactNode;
    /** The buttons of the screen, stuck to the bottom: the main one first. */
    actions?: ReactNode;
    /** The content is a state (icon, title, text): centered in the free space. */
    centered?: boolean;
    /** In place of «Confidencial», for a page that collects nothing: a link at the right, or `null` for none. */
    aside?: ReactNode;
    /** The seal links to the landing from this surface; without it, the image alone (a survey in the middle). */
    seal?: SealSurface | undefined;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-dvh flex-col bg-background text-lg leading-7">
            {company !== undefined && (
                <div className="sticky top-0 z-10">
                    <header className="flex min-h-[60px] shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b bg-card px-4 py-2">
                        {onBack !== undefined && (
                            <Button
                                type="button"
                                variant="ghost"
                                className="-ml-3 text-primary"
                                onClick={onBack}
                            >
                                <ArrowLeft aria-hidden />
                                Atrás
                            </Button>
                        )}
                        <p
                            className={cn(
                                'min-w-0 text-base font-semibold break-words',
                                onBack !== undefined &&
                                    'flex-1 truncate text-right',
                            )}
                        >
                            <CompanyMark name={company} className="h-10" />
                        </p>
                        {aside === undefined ? (
                            <p className="flex shrink-0 items-center gap-1.5 text-base font-medium text-primary">
                                <Lock aria-hidden="true" className="size-4" />
                                <span
                                    className={cn(
                                        onBack !== undefined && 'sr-only',
                                    )}
                                >
                                    Confidencial
                                </span>
                            </p>
                        ) : (
                            aside
                        )}
                    </header>
                    {progress !== undefined && (
                        <div className="border-b bg-background px-4 py-3">
                            <div className="mx-auto w-full max-w-xl">
                                {progress}
                            </div>
                        </div>
                    )}
                </div>
            )}
            <main
                className={cn(
                    'flex w-full flex-1 justify-center overflow-x-clip px-4 pt-6 pb-6 [view-transition-name:page] md:px-6 md:py-10',
                    centered && 'items-center pb-[12dvh] md:pb-[12dvh]',
                )}
            >
                {children}
            </main>
            {actions !== undefined && (
                <div className="sticky bottom-0 z-10 border-t bg-background px-4 pt-3 pb-4 md:px-6">
                    <div className="mx-auto flex w-full max-w-xl flex-col gap-2.5">
                        {actions}
                    </div>
                </div>
            )}
            <footer className="flex justify-center px-4 py-3.5">
                <Seal link={seal} className="h-4" />
            </footer>
        </div>
    );
}
