import { MapPin, Plus } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import SettingsCareersLocationRow from '@/components/recruitment/settings-careers-location-row';
import SettingsCareersLocationSheet from '@/components/recruitment/settings-careers-location-sheet';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { CareersLocationRow, Paginated } from '@/types';

/** The centers the careers page shows, with their public address and photo, a page at a time. */
export default function SettingsCareersLocations({
    locations,
    canManage,
}: {
    locations: Paginated<CareersLocationRow>;
    canManage: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const add = canManage ? (
        <Button onClick={() => setAdding(true)}>
            <Plus />
            Agregar centro
        </Button>
    ) : undefined;

    return (
        <section aria-labelledby="careers-locations" className="grid gap-4">
            <div className="flex flex-wrap items-end justify-between gap-4">
                <div className="grid gap-1">
                    <h2
                        id="careers-locations"
                        className="text-lg leading-[26px] font-semibold"
                    >
                        Centros de trabajo
                    </h2>
                    <p className="max-w-[620px] text-sm text-muted-foreground">
                        Dónde queda cada centro y cómo llegar: lo ve quien se
                        postula a una vacante de ese lugar.
                    </p>
                </div>
                {locations.total > 0 && add}
            </div>
            <SettingsCareersLocationSheet
                open={adding}
                onOpenChange={setAdding}
                location={null}
            />
            {locations.total === 0 ? (
                <EmptyState
                    icon={MapPin}
                    title="Aún no muestras ningún centro"
                    action={add}
                >
                    Agrega la dirección pública de tus centros para que quien se
                    postula sepa a dónde llegar.
                </EmptyState>
            ) : (
                <>
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Centros de la página de empleos
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Centro</TableHead>
                                <TableHead>Dirección pública</TableHead>
                                <TableHead className="w-28">Foto</TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {locations.data.map((location) => (
                                <SettingsCareersLocationRow
                                    key={location.id}
                                    location={location}
                                    canManage={canManage}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={locations}
                        label="Páginas de centros"
                        pinned={false}
                    />
                </>
            )}
        </section>
    );
}
