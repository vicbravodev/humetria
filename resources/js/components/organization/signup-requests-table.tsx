import ChooseBox from '@/components/humetria/choose-box';
import SignupRequestRow from '@/components/organization/signup-request-row';
import {
    Table,
    TableBody,
    TableCaption,
    TableHead,
    TableHeader,
    TableRow,
} from '@/components/ui/table';
import type { IdSelection } from '@/hooks/use-id-selection';
import type { SignupRequestRow as Row } from '@/types';

/**
 * The requests of a tab, newest first (pantalla Solicitudes): who, where, when, and what they may repeat. One that waits
 * for a decision opens its review with «Revisar»; on «Por revisar», those that need nothing from RH can be ticked.
 */
export default function SignupRequestsTable({
    requests,
    selection,
    onReview,
}: {
    requests: Row[];
    /** The ticked requests, on the tab that ticks; null elsewhere. */
    selection: IdSelection | null;
    onReview: (request: Row) => void;
}) {
    const waiting = requests.some((request) => request.status === 'pending');
    const ticks =
        selection !== null && requests.some((request) => request.batchable);

    return (
        <Table>
            <TableCaption className="sr-only">
                Solicitudes de alta, las más recientes primero
            </TableCaption>
            <TableHeader>
                <TableRow>
                    {ticks && (
                        <TableHead className="w-11">
                            <ChooseBox
                                checked={selection.allChosen}
                                onChange={selection.toggleAll}
                                name="Elegir todas"
                            />
                        </TableHead>
                    )}
                    <TableHead>Persona</TableHead>
                    <TableHead>Centro</TableHead>
                    <TableHead>Sexo</TableHead>
                    <TableHead>Enviada</TableHead>
                    <TableHead>Avisos</TableHead>
                    {waiting && (
                        <TableHead>
                            <span className="sr-only">Acciones</span>
                        </TableHead>
                    )}
                </TableRow>
            </TableHeader>
            <TableBody>
                {requests.map((request) => (
                    <SignupRequestRow
                        key={request.id}
                        request={request}
                        choose={
                            ticks
                                ? {
                                      chosen: selection.isChosen(request.id),
                                      onChange: (checked) =>
                                          selection.toggle(request.id, checked),
                                  }
                                : null
                        }
                        actions={waiting}
                        onReview={onReview}
                    />
                ))}
            </TableBody>
        </Table>
    );
}
