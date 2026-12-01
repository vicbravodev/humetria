import { Head } from '@inertiajs/react';
import NoticePreferences from '@/components/worker-access/notice-preferences';
import WorkerFrame from '@/components/worker-frame';
import { home } from '@/routes/worker';
import type { NoticePreference } from '@/types';

/** «Mis avisos» in the person's portal, in usted: which notices also come by WhatsApp. */
export default function Notices({
    slug,
    company,
    mobileEnding,
    topics,
}: {
    slug: string;
    company: string;
    hasMobile: boolean;
    mobileEnding: string | null;
    topics: NoticePreference[];
}) {
    return (
        <WorkerFrame company={company} back={home.url(slug)}>
            <Head title="Mis avisos" />
            <NoticePreferences
                slug={slug}
                mobileEnding={mobileEnding}
                topics={topics}
            />
        </WorkerFrame>
    );
}
