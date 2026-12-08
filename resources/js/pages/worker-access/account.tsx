import { Head } from '@inertiajs/react';
import HomeAccount from '@/components/worker-access/home-account';
import type { PortalFrame, ProofStep } from '@/types';

/** «Cuenta», with the person's session open. */
export default function Account(props: {
    company: string;
    name: string;
    slug: string;
    frame: PortalFrame;
    keyUrl: string | null;
    hasKey: boolean;
    /** Where this phone prepares to sign marks without a connection; null for a company without the registro de jornada. */
    deviceKey: {
        optionsUrl: string;
        storeUrl: string;
        proof: ProofStep;
    } | null;
    leaveUrl: string;
}) {
    return (
        <>
            <Head title="Su cuenta" />
            <HomeAccount {...props} />
        </>
    );
}
