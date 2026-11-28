import { useState } from 'react';
import Pagination from '@/components/humetria/pagination';
import HiringRequisitionCard from '@/components/recruitment/hiring-requisition-card';
import HiringRequisitionSheet from '@/components/recruitment/hiring-requisition-sheet';
import { Button } from '@/components/ui/button';
import type { HiringRequisitionRow, Paginated } from '@/types';

/** «Plazas que pidió»: each requisition with where it stands, and «Pedir una plaza». */
export default function HiringRequisitions({
    slug,
    requisitions,
}: {
    slug: string;
    requisitions: Paginated<HiringRequisitionRow>;
}) {
    const [asking, setAsking] = useState(false);

    return (
        <section
            aria-labelledby="my-requisitions"
            className="flex flex-col gap-2"
        >
            <h2
                id="my-requisitions"
                className="text-caption font-medium tracking-wide text-muted-foreground uppercase"
            >
                Plazas que pidió
            </h2>
            {requisitions.total > 0 && (
                <ul className="flex flex-col gap-3">
                    {requisitions.data.map((requisition) => (
                        <HiringRequisitionCard
                            key={requisition.id}
                            slug={slug}
                            requisition={requisition}
                        />
                    ))}
                </ul>
            )}
            <Pagination
                page={requisitions}
                label="Páginas de sus plazas"
                pinned={false}
            />
            <Button
                variant="outline"
                className="h-12 w-full text-base"
                onClick={() => setAsking(true)}
            >
                Pedir una plaza
            </Button>
            <HiringRequisitionSheet
                slug={slug}
                requisition={null}
                open={asking}
                onOpenChange={setAsking}
            />
        </section>
    );
}
