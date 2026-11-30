import AgreementForm from '@/components/seating/agreement-form';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';

/** A position whose seat goes apart and has no agreement on pauses yet (board LS-Plan), with the way to register it. */
export default function AgreementMissingRow({
    name,
    workCenterId,
    canManage,
}: {
    name: string;
    workCenterId: string;
    canManage: boolean;
}) {
    return (
        <TableRow>
            <TableCell className="font-medium">{name}</TableCell>
            <TableCell>
                <Badge variant="warning">Sin acuerdo</Badge>
            </TableCell>
            <TableCell>—</TableCell>
            <TableCell>
                {canManage && (
                    <AgreementForm
                        workCenterId={workCenterId}
                        trigger={
                            <button
                                type="button"
                                className="touch-hit rounded-sm font-medium text-primary underline-offset-4 hover:underline focus-visible:outline-2 focus-visible:outline-offset-2 focus-visible:outline-ring"
                            >
                                Registrar acuerdo
                                <span className="sr-only"> de {name}</span>
                            </button>
                        }
                    />
                )}
            </TableCell>
        </TableRow>
    );
}
