import { Head } from '@inertiajs/react';
import ActaVerification from '@/components/signatures/acta-verification';
import type { VerifyProps } from '@/types';

/** The public page the QR of a printed acta opens (spec §9). */
export default function Verify(props: VerifyProps) {
    return (
        <>
            <Head title="Verificación de firma" />
            <ActaVerification {...props} />
        </>
    );
}
