import { UserCheck } from 'lucide-react';
import { useState } from 'react';
import EmptyState from '@/components/humetria/empty-state';
import Pagination from '@/components/humetria/pagination';
import StackedTable from '@/components/humetria/stacked-table';
import SettingsHiringDialog from '@/components/recruitment/settings-hiring-dialog';
import SettingsHiringRow from '@/components/recruitment/settings-hiring-row';
import { Button } from '@/components/ui/button';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { HiringManagerRow, Paginated } from '@/types';

/** «Jefes que contratan»: who answers for hiring from their portal, and the button to mark one more. */
export default function SettingsHiring({
    managers,
    canManage,
}: {
    managers: Paginated<HiringManagerRow>;
    canManage: boolean;
}) {
    const [adding, setAdding] = useState(false);
    const mark = canManage && (
        <Button onClick={() => setAdding(true)}>Marcar a un jefe</Button>
    );

    return (
        <section aria-label="Jefes que contratan" className="grid gap-4">
            <div className="flex flex-wrap items-center justify-between gap-4">
                <p className="max-w-[620px] text-muted-foreground">
                    Quien tiene la marca ve «Contratación» en su portal: pide
                    requisiciones, ve a los candidatos de sus vacantes y da su
                    evaluación. No mueve etapas ni hace ofertas.
                </p>
                {managers.total > 0 && mark}
            </div>
            <SettingsHiringDialog open={adding} onOpenChange={setAdding} />
            {managers.total === 0 ? (
                <EmptyState
                    icon={UserCheck}
                    title="Nadie tiene la marca todavía"
                    action={mark}
                >
                    Marca a los jefes que piden plazas y entrevistan: lo harán
                    desde su portal, sin cuenta del panel.
                </EmptyState>
            ) : (
                <div className="max-w-[960px]">
                    <StackedTable>
                        <TableCaption className="sr-only">
                            Jefes que contratan
                        </TableCaption>
                        <TableHeader>
                            <TableRow>
                                <TableHead>Persona</TableHead>
                                <TableHead className="text-right">
                                    Vacantes
                                </TableHead>
                                <TableHead className="text-right">
                                    Requisiciones
                                </TableHead>
                                <TableHead>Desde</TableHead>
                                <TableHead className="w-0">
                                    <span className="sr-only">Acciones</span>
                                </TableHead>
                            </TableRow>
                        </TableHeader>
                        <TableBody>
                            {managers.data.map((manager) => (
                                <SettingsHiringRow
                                    key={manager.employeeId}
                                    manager={manager}
                                    canManage={canManage}
                                />
                            ))}
                        </TableBody>
                    </StackedTable>
                    <Pagination
                        page={managers}
                        label="Páginas de jefes que contratan"
                        pinned={false}
                    />
                </div>
            )}
        </section>
    );
}
