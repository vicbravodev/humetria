import { Head, setLayoutProps } from '@inertiajs/react';
import { Factory } from 'lucide-react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import SeatForm from '@/components/seating/seat-form';
import SeatsTable from '@/components/seating/seats-table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { seatingCrumbs } from '@/lib/seating/crumbs';
import type {
    Paginated,
    SeatEditing,
    SeatFeatureOption,
    SeatOption,
    SeatRow,
    Shortfall,
} from '@/types';

export default function SeatingSeats({
    workCenter,
    seats,
    editing,
    shortfalls,
    shortfallNote,
    canManage,
    kinds,
    uses,
    conditions,
    features,
}: {
    workCenter: { id: string; name: string };
    seats: Paginated<SeatRow>;
    editing: SeatEditing | null;
    shortfalls: Shortfall[];
    shortfallNote: string;
    canManage: boolean;
    kinds: SeatOption[];
    uses: SeatOption[];
    conditions: SeatOption[];
    features: SeatFeatureOption[];
}) {
    const tenantSlug = useTenantSlug();
    setLayoutProps({
        breadcrumbs: seatingCrumbs(tenantSlug, workCenter, {
            title: 'Asientos',
        }),
    });
    const choices = { kinds, uses, conditions, features };
    const register = canManage ? (
        <SeatForm workCenterId={workCenter.id} seat={null} {...choices} />
    ) : null;

    return (
        <>
            <Head title={`Asientos · ${workCenter.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Asientos"
                    facts={[{ icon: Factory, text: workCenter.name }]}
                >
                    {register}
                </PageHeader>
                {shortfalls.length > 0 && (
                    <Notice>
                        <strong>
                            {shortfalls.length === 1
                                ? '1 puesto parece tener menos asientos que personas a la vez:'
                                : `${shortfalls.length} puestos parecen tener menos asientos que personas a la vez:`}
                        </strong>{' '}
                        {shortfalls
                            .map(
                                (item) =>
                                    `${item.name} (${item.seats} de ${item.maxPeopleAtOnce})`,
                            )
                            .join(', ')}
                        . {shortfallNote}
                    </Notice>
                )}
                <SeatsTable
                    workCenterId={workCenter.id}
                    seats={seats}
                    canManage={canManage}
                    register={register}
                />
                {canManage && editing !== null && (
                    <SeatForm
                        key={editing.id}
                        workCenterId={workCenter.id}
                        seat={editing}
                        {...choices}
                    />
                )}
            </div>
        </>
    );
}
