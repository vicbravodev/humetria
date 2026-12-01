import CompanyMark from '@/components/company-mark';
import Seal from '@/components/humetria/seal';
import type { ReactNode } from 'react';

/**
 * The frame of the public careers pages (base: complaints-public/public-shell, boards empleos and vacante-publica): the
 * company's mark and the page's actions in the header, Humetría only as the seal at the foot, with the company's notice
 * for candidates. On a phone the page's main action sticks to the bottom (`bar`), where the thumb is. No menu, no account.
 */
export default function CareersShell({
    company,
    actions,
    bar,
    privacyNotice,
    children,
}: {
    company: string;
    /** The header's buttons, beside the company's mark. */
    actions?: ReactNode;
    /** What sticks to the bottom on a phone. */
    bar?: ReactNode;
    privacyNotice?: string | null;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-dvh flex-col bg-background text-lg leading-7">
            <header className="sticky top-0 z-10 flex h-[60px] shrink-0 items-center justify-between gap-3 border-b bg-card px-4">
                <p className="min-w-0 truncate text-base font-semibold">
                    <CompanyMark name={company} badge className="h-8" />
                </p>
                {actions}
            </header>
            <main className="flex flex-1 flex-col">{children}</main>
            {bar !== undefined && (
                <div className="sticky bottom-0 z-10 flex items-center gap-2.5 border-t bg-background px-4 pt-3 pb-4 md:hidden">
                    {bar}
                </div>
            )}
            <footer className="flex flex-col items-center gap-2.5 border-t px-4 py-5">
                {privacyNotice !== undefined && privacyNotice !== null && (
                    <details
                        id="aviso"
                        className="w-full max-w-3xl text-center"
                    >
                        <summary className="inline-flex min-h-11 cursor-pointer items-center text-base font-medium text-primary hover:text-foreground">
                            Aviso de privacidad para candidatos
                        </summary>
                        <p className="mt-3 text-left text-base whitespace-pre-line text-muted-foreground">
                            {privacyNotice}
                        </p>
                    </details>
                )}
                <Seal link="empleos" className="h-4" />
            </footer>
        </div>
    );
}
