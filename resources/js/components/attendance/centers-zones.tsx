import CenterCard from '@/components/attendance/center-card';
import Pagination from '@/components/humetria/pagination';
import type { ModedCenter, Paginated } from '@/types';

/** The centers in use, a page at a time, each with whether its people can mark in it and what it lacks. */
export default function CentersZones({
    centers,
    requiresQr,
}: {
    centers: Paginated<ModedCenter>;
    requiresQr: boolean;
}) {
    return (
        <div className="flex scroll-mt-4 flex-col gap-4">
            <div className="grid gap-4 min-[1100px]:grid-cols-2">
                {centers.data.map((center) => (
                    <CenterCard
                        key={center.id}
                        center={center}
                        requiresQr={requiresQr}
                    />
                ))}
            </div>
            <Pagination
                page={centers}
                label="Páginas de centros"
                pinned={false}
            />
        </div>
    );
}
