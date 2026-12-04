import { Head } from '@inertiajs/react';
import KioskCodeForm from '@/components/attendance/kiosk-code-form';
import PublicFrame from '@/components/public-frame';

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
            <PublicFrame company={company} aside={null} centered>
                <KioskCodeForm slug={slug} codeMinutes={codeMinutes} />
            </PublicFrame>
        </>
    );
}
