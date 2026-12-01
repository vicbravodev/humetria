import StackedTable from '@/components/humetria/stacked-table';
import PrivacyRequestRow from '@/components/recruitment/privacy-request-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { DataRequestRow, PrivacyAction } from '@/types';

/** The page of ARCO requests as a table with a muted header; on a phone each row becomes a card. */
export default function PrivacyRequestsTable({
    requests,
    answered,
    today,
    onAct,
}: {
    requests: DataRequestRow[];
    answered: boolean;
    today: string;
    onAct: (request: DataRequestRow, action: PrivacyAction) => void;
}) {
    return (
        <div className="overflow-x-auto card">
            <StackedTable>
                <TableCaption className="sr-only">
                    Solicitudes de candidatos sobre sus datos
                </TableCaption>
                <TableHeader className="bg-muted">
                    <TableRow>
                        <TableHead>Quién la pidió</TableHead>
                        <TableHead>Qué pide</TableHead>
                        <TableHead>Recibida</TableHead>
                        <TableHead>{answered ? 'Atendida' : 'Plazo'}</TableHead>
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    </TableRow>
                </TableHeader>
                <TableBody>
                    {requests.map((request) => (
                        <PrivacyRequestRow
                            key={request.id}
                            request={request}
                            today={today}
                            onAct={(action) => onAct(request, action)}
                        />
                    ))}
                </TableBody>
            </StackedTable>
        </div>
    );
}
