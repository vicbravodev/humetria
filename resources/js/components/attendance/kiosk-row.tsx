import { useState } from 'react';
import EditScreenDialog from '@/components/attendance/edit-screen-dialog';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { Badge } from '@/components/ui/badge';
import { TableCell, TableRow } from '@/components/ui/table';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { shortMoment } from '@/lib/attendance/corrections';
import {
    revokeScreenText,
    screenBadge,
    screenSeen,
} from '@/lib/attendance/kiosk-screens';
import { destroy, reissue } from '@/routes/tenant/attendance/kiosks';
import type { KioskScreen } from '@/types';

type Asking = 'edit' | 'reissue' | 'revoke' | null;

/**
 * A QR screen: its name and state, whether it takes marks with a badge and a PIN, when it was issued and last seen; its menu
 * edits it, issues its link again while never seen, and revokes it while not yet, each in its own dialog.
 */
export default function KioskRow({
    screen,
    canManage,
    active,
}: {
    screen: KioskScreen;
    canManage: boolean;
    /** How many screens of the center show the code. */
    active: number;
}) {
    const tenantSlug = useTenantSlug();
    const [asking, setAsking] = useState<Asking>(null);
    const route = { tenant: tenantSlug, kiosk: screen.id };
    const badge = screenBadge(screen.state);
    const dialog = (which: Exclude<Asking, null>) => ({
        open: asking === which,
        onOpenChange: (open: boolean) => setAsking(open ? which : null),
    });
    const items: RowMenuItem[] = [
        { label: 'Editar', onSelect: () => setAsking('edit') },
        ...(screen.state === 'issued'
            ? [
                  {
                      label: 'Volver a emitir',
                      onSelect: () => setAsking('reissue'),
                  },
              ]
            : []),
        {
            label: 'Revocar',
            destructive: true,
            onSelect: () => setAsking('revoke'),
        },
    ];

    return (
        <TableRow>
            {/* On a phone the menu stays beside the name, not alone on a row of its own. */}
            <TableCell className="whitespace-normal max-md:min-w-0 max-md:flex-1">
                <span className="flex flex-col items-start gap-1.5">
                    <span className="flex flex-wrap items-center gap-2">
                        <span className="font-medium">{screen.name}</span>
                        <Badge variant={badge.variant}>{badge.label}</Badge>
                        {screen.mayPunch && screen.state !== 'revoked' && (
                            <Badge variant="outline">
                                Marca con gafete y PIN
                            </Badge>
                        )}
                    </span>
                    <span className="text-sm text-muted-foreground tabular-nums">
                        {`Emitida el ${shortMoment(screen.issuedAt)} · ${screenSeen(screen)}`}
                    </span>
                </span>
            </TableCell>
            {canManage && (
                <TableCell className="text-right max-md:self-start">
                    {screen.state !== 'revoked' && (
                        <>
                            <RowMenu
                                label={`Acciones de «${screen.name}»`}
                                items={items}
                            />
                            <EditScreenDialog
                                screen={screen}
                                {...dialog('edit')}
                            />
                            <ConfirmDialog
                                {...dialog('reissue')}
                                title={`¿Emitir un enlace nuevo para «${screen.name}»?`}
                                description="El enlace y el código anteriores dejan de funcionar, aunque alguien ya los haya abierto. Los nuevos se muestran una sola vez."
                                confirmLabel="Emitir enlace"
                                form={reissue.form(route)}
                                preserveScroll
                                destructive={false}
                            />
                            <ConfirmDialog
                                {...dialog('revoke')}
                                title={`¿Revocar «${screen.name}»?`}
                                description={revokeScreenText(
                                    screen.state,
                                    active,
                                )}
                                confirmLabel="Revocar pantalla"
                                form={destroy.form(route)}
                                preserveScroll
                            />
                        </>
                    )}
                </TableCell>
            )}
        </TableRow>
    );
}
