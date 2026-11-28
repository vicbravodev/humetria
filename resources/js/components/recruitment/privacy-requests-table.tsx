import StackedTable from '@/components/humetria/stacked-table';
import PrivacyRequestRow from '@/components/recruitment/privacy-request-row';
import {
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { DataRequestRow } from '@/types';

/** The page of ARCO requests as a table with a muted header; on a phone each row becomes a card. */
export default function PrivacyRequestsTable({
    requests,
    answered,
    today,
    onAnswer,
    onDeliver,
}: {
    requests: DataRequestRow[];
    answered: boolean;
    today: string;
    onAnswer: (request: DataRequestRow) => void;
    onDeliver: (request: DataRequestRow) => void;
}) {
    return (
        <div className="overflow-x-auto rounded-[14px] border bg-card">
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
                            onAnswer={() => onAnswer(request)}
                            onDeliver={() => onDeliver(request)}
                        />
                    ))}
                </TableBody>
            </StackedTable>
        </div>
    );
}
