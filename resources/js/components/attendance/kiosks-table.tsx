import KioskRow from '@/components/attendance/kiosk-row';
import StackedTable from '@/components/humetria/stacked-table';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { KioskScreen } from '@/types';

/** A page of a center's QR screens: state, with when issued and last seen under it, and for whoever may, the way to issue again or revoke. */
export default function KiosksTable({
    kiosks,
    canManage,
    active,
}: {
    kiosks: KioskScreen[];
    canManage: boolean;
    active: number;
}) {
    return (
        <StackedTable>
            <TableHeader>
                <TableRow>
                    <TableHead>Pantalla</TableHead>
                    {canManage && (
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {kiosks.map((screen) => (
                    <KioskRow
                        key={screen.id}
                        screen={screen}
                        canManage={canManage}
                        active={active}
                    />
                ))}
            </TableBody>
        </StackedTable>
    );
}
