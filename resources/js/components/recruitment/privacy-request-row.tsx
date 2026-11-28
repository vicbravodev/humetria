import { router } from '@inertiajs/react';
import { Check, Download, Send } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { dueBadge } from '@/lib/recruitment/privacy';
import type { DataRequestRow } from '@/types';

/** One request: who asked and what, when it arrived, its clock (or when it was answered) and what may be done with it. */
export default function PrivacyRequestRow({
    request,
    today,
    onAnswer,
}: {
    request: DataRequestRow;
    today: string;
    onAnswer: () => void;
}) {
    const open = request.answeredOn === null;
    const due = dueBadge(request.dueOn, today);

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
                {open ? (
                    <Badge variant={due.variant}>{due.label}</Badge>
                ) : (
                    <span className="flex flex-col items-start gap-1">
                        <span className="text-muted-foreground tabular-nums">
                            Atendida el {request.answeredOn}
                        </span>
                        {request.deliveryFailed && (
                            <Badge variant="destructive">
                                El correo no salió
                            </Badge>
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
                        ...(request.resendUrl !== null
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
