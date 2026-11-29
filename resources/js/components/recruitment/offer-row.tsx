import { router } from '@inertiajs/react';
import { Check, Eye, Pencil, Send, XCircle } from 'lucide-react';
import { useState } from 'react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortDate } from '@/lib/calendar-date';
import { IN_PLAY, OFFER_STATUS } from '@/lib/recruitment/offers';
import { index, send, withdraw } from '@/routes/tenant/recruitment/offers';
import type { OfferRow as Row } from '@/types';

/** One offer: who and for which vacancy, its pay and version, its first day, where it stands and what may be done with it. */
export default function OfferRow({
    offer,
    canManage,
    onRevise,
}: {
    offer: Row;
    canManage: boolean;
    onRevise: () => void;
}) {
    const tenant = useTenantSlug();
    const [withdrawing, setWithdrawing] = useState(false);
    const status = OFFER_STATUS[offer.status];
    const inPlay = IN_PLAY.includes(offer.status);
    const view = index.url(tenant, { query: { tab: 'all', offer: offer.id } });
    const items: RowMenuItem[] = [
        { label: 'Ver oferta', icon: Eye, href: view },
        ...(canManage && offer.status === 'approved'
            ? [
                  {
                      label: 'Enviar oferta',
                      icon: Send,
                      onSelect: () =>
                          router.post(send.url({ tenant, offer: offer.id })),
                  },
              ]
            : []),
        ...(canManage && inPlay
            ? [
                  {
                      label: 'Hacer una versión nueva',
                      icon: Pencil,
                      onSelect: onRevise,
                  },
              ]
            : []),
        ...(canManage && offer.status === 'sent'
            ? [{ label: 'Registrar respuesta a mano', icon: Check, href: view }]
            : []),
        ...(canManage && inPlay
            ? [
                  {
                      label: 'Retirar oferta',
                      icon: XCircle,
                      onSelect: () => setWithdrawing(true),
                      destructive: true,
                  },
              ]
            : []),
    ];

    return (
        <TableRow>
            <TableCell className="whitespace-normal max-md:w-full">
                <span className="flex min-w-0 flex-col md:min-w-60">
                    <span className="font-medium">{offer.candidate}</span>
                    <span className="text-sm text-muted-foreground">
                        {offer.vacancy}
                    </span>
                </span>
            </TableCell>
            <TableCell>
                <span className="flex flex-col">
                    <span className="tabular-nums">{offer.pay}</span>
                    <span className="text-sm text-muted-foreground">
                        Versión {offer.version}
                    </span>
                </span>
            </TableCell>
            <TableCell className="tabular-nums">
                {shortDate(offer.startOn)}
            </TableCell>
            <TableCell>
                <span className="flex flex-col items-start gap-1">
                    <Badge variant={status.variant}>{status.label}</Badge>
                    {offer.note !== '' && (
                        <span className="text-sm text-muted-foreground">
                            {offer.note}
                        </span>
                    )}
                </span>
            </TableCell>
            <TableCell className="text-right">
                <RowMenu
                    label={`Acciones de la oferta de ${offer.candidate}`}
                    items={items}
                />
                <ConfirmDialog
                    open={withdrawing}
                    onOpenChange={setWithdrawing}
                    title="¿Retirar la oferta?"
                    description={`${offer.candidate} ya no podrá aceptarla desde su enlace. Su postulación se queda en la etapa en que está.`}
                    confirmLabel="Retirar oferta"
                    dismissLabel="Volver"
                    form={withdraw.form({ tenant, offer: offer.id })}
                />
            </TableCell>
        </TableRow>
    );
}
