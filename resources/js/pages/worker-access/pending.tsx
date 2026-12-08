import { Head } from '@inertiajs/react';
import HomePending from '@/components/worker-access/home-pending';
import type { PortalFrame } from '@/types';

/** «Pendientes», with the person's session open. */
export default function Pending(props: {
    company: string;
    slug: string;
    frame: PortalFrame;
}) {
    return (
        <>
            <Head title="Mis pendientes" />
            <HomePending {...props} />
        </>
    );
}
