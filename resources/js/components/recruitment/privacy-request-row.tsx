import { router } from '@inertiajs/react';
import { Check, Download, HandHelping, Send } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { deliveryNote, dueBadge } from '@/lib/recruitment/privacy';
import type { DataRequestRow } from '@/types';

/**
 * One request: who asked and what, when it arrived, its clock while it is owed (with why, once answered) or when it was
 * fulfilled, and what may be done with it.
 */
export default function PrivacyRequestRow({
    request,
    today,
    onAnswer,
    onDeliver,
}: {
    request: DataRequestRow;
    today: string;
    onAnswer: () => void;
    onDeliver: () => void;
}) {
    const open = request.answeredOn === null;
    const due = dueBadge(request.dueOn, today);
    const note = deliveryNote(request);

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex min-w-0 flex-col md:min-w-55">
                    <span className="font-medium">{request.who}</span>
                    {request.email !== null && (
                        <span className="text-sm text-muted-foreground">
                            {request.email}
                        </span>
                    )}
                </span>
            </TableCell>
            <TableCell className="whitespace-normal">{request.kind}</TableCell>
            <TableCell className="text-muted-foreground tabular-nums">
                {request.receivedOn}
            </TableCell>
            <TableCell>
                {request.delivered ? (
                    <span className="text-muted-foreground tabular-nums">
                        Atendida el {request.answeredOn}
                    </span>
                ) : (
                    <span className="flex flex-col items-start gap-1">
                        <Badge variant={due.variant}>{due.label}</Badge>
                        {note !== null && (
                            <span className="text-sm text-muted-foreground">
                                {note}
                            </span>
                        )}
                    </span>
                )}
            </TableCell>
            <TableCell className="text-right">
                <RowMenu
                    label={`Acciones de la solicitud de ${request.email ?? request.who}`}
                    items={[
                        {
                            label: 'Exportar sus datos',
                            icon: Download,
                            onSelect: () =>
                                window.location.assign(request.exportUrl),
                        },
                        ...(open
                            ? [
                                  {
                                      label: 'Registrar respuesta',
                                      icon: Check,
                                      onSelect: onAnswer,
                                  },
                              ]
                            : []),
                        ...(request.deliverUrl !== null
                            ? [
                                  {
                                      label: 'Registrar entrega por otro medio',
                                      icon: HandHelping,
                                      onSelect: onDeliver,
                                  },
                              ]
                            : []),
                        ...(request.resendUrl !== null && !request.noEmail
                            ? [
                                  {
                                      label: 'Reenviar respuesta',
                                      icon: Send,
                                      onSelect: () =>
                                          request.resendUrl !== null &&
                                          router.post(
                                              request.resendUrl,
                                              {},
                                              { preserveScroll: true },
                                          ),
                                  },
                              ]
                            : []),
                    ]}
                />
            </TableCell>
        </TableRow>
    );
}
