import { Head } from '@inertiajs/react';
import KioskCodeForm from '@/components/attendance/kiosk-code-form';
import CompanyMark from '@/components/company-mark';
import Logo from '@/components/humetria/logo';

/**
 * Where a tablet without a camera opens its new QR screen: it types the six digits RH was given with the screen's link.
 * No account; nothing of any screen until a code opens one. Speaks «usted», as the screen itself.
 */
export default function KioskCode({
    slug,
    company,
    codeMinutes,
}: {
    /** The company's, for the address the code goes to. */
    slug: string;
    company: string;
    codeMinutes: number;
}) {
    return (
        <>
            <Head title={`Abrir la pantalla del QR · ${company}`} />
            <main className="flex min-h-dvh flex-col gap-8 bg-background p-6 text-foreground sm:p-10">
                <header className="text-h3">
                    <CompanyMark name={company} className="h-12" />
                </header>
                <section className="flex flex-1 items-center justify-center">
                    <KioskCodeForm slug={slug} codeMinutes={codeMinutes} />
                </section>
                <footer className="flex justify-end">
                    <Logo kind="seal" className="h-4" />
                </footer>
            </main>
        </>
    );
}
