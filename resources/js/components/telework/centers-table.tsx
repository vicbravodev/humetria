import StackedTable from '@/components/humetria/stacked-table';
import CenterRouteRow from '@/components/telework/center-route-row';
import {
    TableBody,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { CenterCard } from '@/types';

/** «En cada centro»: one row per center, a card on a phone, with where its route stands and the way into it. */
export default function CentersTable({ centers }: { centers: CenterCard[] }) {
    return (
        <StackedTable>
            <TableHeader>
                <TableRow>
                    <TableHead>Centro</TableHead>
                    <TableHead>Personas</TableHead>
                    <TableHead>Dónde va</TableHead>
                    <TableHead>Lo siguiente</TableHead>
                    <TableHead>
                        <span className="sr-only">Acciones</span>
                    </TableHead>
                </TableRow>
            </TableHeader>
            <TableBody>
                {centers.map((card) => (
                    <CenterRouteRow key={card.id} card={card} />
                ))}
            </TableBody>
        </StackedTable>
    );
}
