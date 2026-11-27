import { Head } from '@inertiajs/react';
import WrittenSheet from '@/components/telework/written-sheet';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { show } from '@/routes/portal/telework';
import type { WrittenDocument } from '@/types';

/** A document of the company written with questions, as the person reads it from their portal before confirming it. */
export default function PortalDocument({
    slug,
    document,
}: {
    slug: string;
    document: WrittenDocument;
}) {
    return (
        <WorkerFrame company={document.company} back={show.url(slug)}>
            <Head title={document.title} />
            <WrittenSheet document={document} />
        </WorkerFrame>
    );
}
