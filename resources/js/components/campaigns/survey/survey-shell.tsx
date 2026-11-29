import CompanyMark from '@/components/company-mark';
import { Lock } from 'lucide-react';
import type { ReactNode } from 'react';
import Logo from '@/components/humetria/logo';

/**
 * The frame of the survey (design system: SurveyShell): who asks, that it is confidential, and Humetría only as the
 * "hecho con humetría" seal at the foot.
 */
export default function SurveyShell({
    company,
    children,
}: {
    company: string | null;
    children: ReactNode;
}) {
    return (
        <div className="flex min-h-dvh flex-col bg-background text-lg leading-7">
            <header className="flex min-h-[3.75rem] shrink-0 flex-wrap items-center justify-between gap-x-3 gap-y-1 border-b bg-card px-4 py-2">
                <p className="min-w-0 text-base font-semibold break-words">
                    <CompanyMark
                        name={company ?? 'Evaluación'}
                        className="h-8"
                    />
                </p>
                <p className="flex shrink-0 items-center gap-1.5 text-base font-medium text-primary">
                    <Lock aria-hidden="true" className="size-4" />
                    Confidencial
                </p>
            </header>
            <main className="flex w-full flex-1 justify-center overflow-x-clip px-4 pt-6 pb-4 [view-transition-name:page] md:px-6 md:py-10">
                {children}
            </main>
            <footer className="flex justify-center px-4 py-3.5">
                <Logo kind="seal" className="h-4" />
            </footer>
        </div>
    );
}
