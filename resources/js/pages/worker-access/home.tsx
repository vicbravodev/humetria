import { Head } from '@inertiajs/react';
import HomeScreen from '@/components/worker-access/home-screen';
import type { PortalFrame, WorkerDay } from '@/types';

/** The person's start, with their session open. */
export default function Home(props: {
    company: string;
    name: string;
    slug: string;
    /** The bar, and the person's tools with what waits in them. */
    frame: PortalFrame;
    /** Their day, where the company keeps one. */
    day: WorkerDay | null;
    /** The server's time, in milliseconds. */
    now: number;
}) {
    return (
        <>
            <Head title="Mi portal" />
            <HomeScreen {...props} />
        </>
    );
}
