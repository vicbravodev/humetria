import StackedTable from '@/components/humetria/stacked-table';
import OfferRow from '@/components/recruitment/offer-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { OfferRow as Row } from '@/types';

/** The page of offers as a table with a muted header; on a phone each row becomes a card. */
export default function OfferTable({
    offers,
    canManage,
    onRevise,
}: {
    offers: Row[];
    canManage: boolean;
    onRevise: (offer: Row) => void;
}) {
    return (
        <div className="overflow-x-auto rounded-[14px] border bg-card">
            <StackedTable>
                <TableCaption className="sr-only">Ofertas</TableCaption>
                <TableHeader className="bg-muted">
                    <TableRow>
                        <TableHead>Candidato</TableHead>
                        <TableHead>Salario</TableHead>
                        <TableHead>Inicio</TableHead>
                        <TableHead>Estado</TableHead>
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {offers.map((offer) => (
                        <OfferRow
                            key={offer.id}
                            offer={offer}
                            canManage={canManage}
                            onRevise={() => onRevise(offer)}
                        />
                    ))}
                </TableBody>
            </StackedTable>
        </div>
    );
}
