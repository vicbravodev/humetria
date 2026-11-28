import { router } from '@inertiajs/react';
import {
    Archive,
    Ban,
    Bot,
    CalendarCheck,
    Eye,
    ImageIcon,
    LogIn,
    Pencil,
    RotateCcw,
    UserPlus,
} from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import ActivateTenantDialog from '@/components/tenancy/activate-tenant-dialog';
import EditTenantDialog from '@/components/tenancy/edit-tenant-dialog';
import HumiSettingsDialog from '@/components/tenancy/humi-settings-dialog';
import InviteOwnerDialog from '@/components/tenancy/invite-owner-dialog';
import ReactivateTenantDialog from '@/components/tenancy/reactivate-tenant-dialog';
import RestrictTenantDialog from '@/components/tenancy/restrict-tenant-dialog';
import TenantLogoDialog from '@/components/tenancy/tenant-logo-dialog';
import {
    isRestriction,
    restrictionCopy,
    type Restriction,
} from '@/lib/tenant-restriction';
import { activationCopy, ownerAction } from '@/lib/tenant-status';
import { impersonate } from '@/routes/companies';
import type { TenantRow } from '@/types';

type Action =
    | 'activate'
    | 'reactivate'
    | 'invite'
    | 'edit'
    | 'logo'
    | 'humi'
    | Restriction;

const RESTRICTIONS = [
    { restriction: 'read_only', icon: Eye },
    { restriction: 'suspended', icon: Ban },
    { restriction: 'archived', icon: Archive },
] satisfies { restriction: Restriction; icon: typeof Eye }[];

/**
 * Everything the superadmin can do with a company, behind one "…" button so the row stays narrow (RowMenu). Each item
 * opens its dialog; the restrictions it is not already in (read only, suspend, archive) sit apart, the two that cut its
 * people off in the destructive color.
 */
export default function TenantRowActions({
    tenant,
    activationMinDate,
}: {
    tenant: TenantRow;
    activationMinDate: string;
}) {
    const [open, setOpen] = useState<Action | null>(null);
    const dialog = (action: Action) => ({
        tenant,
        open: open === action,
        onOpenChange: (isOpen: boolean) => setOpen(isOpen ? action : null),
    });
    const items: RowMenuItem[] = [
        isRestriction(tenant.status)
            ? {
                  label: 'Reactivar',
                  icon: RotateCcw,
                  onSelect: () => setOpen('reactivate'),
              }
            : {
                  label: activationCopy(tenant.status).action,
                  icon: CalendarCheck,
                  onSelect: () => setOpen('activate'),
              },
        {
            label: ownerAction(tenant.owner),
            icon: UserPlus,
            onSelect: () => setOpen('invite'),
        },
        ...(tenant.owner === null
            ? []
            : [
                  {
                      label: 'Entrar como owner',
                      icon: LogIn,
                      // Another person's session: nothing prefetched as the superadmin carries over. Sent on select,
                      // as the link it was: the page is left, so the menu need not close first.
                      onSelect: () => {
                          router.flushAll();
                          router.visit(impersonate(tenant.id));
                      },
                  },
              ]),
        { label: 'Editar', icon: Pencil, onSelect: () => setOpen('edit') },
        {
            label: 'Logo y color',
            icon: ImageIcon,
            onSelect: () => setOpen('logo'),
        },
        { label: 'Asistente Humi', icon: Bot, onSelect: () => setOpen('humi') },
        ...RESTRICTIONS.filter(
            ({ restriction }) => restriction !== tenant.status,
        ).map(({ restriction, icon }) => ({
            label: restrictionCopy(restriction, tenant.trade_name).action,
            icon,
            apart: true,
            destructive: restriction !== 'read_only',
            onSelect: () => setOpen(restriction),
        })),
    ];

    return (
        <>
            <RowMenu
                label={`Acciones de ${tenant.trade_name}`}
                items={items}
                test="tenant-actions"
            />
            <ActivateTenantDialog
                {...dialog('activate')}
                minDate={activationMinDate}
            />
            <InviteOwnerDialog {...dialog('invite')} />
            <EditTenantDialog {...dialog('edit')} />
            <TenantLogoDialog {...dialog('logo')} />
            <HumiSettingsDialog
                tenantId={tenant.id}
                tradeName={tenant.trade_name}
                open={open === 'humi'}
                onOpenChange={(isOpen) => setOpen(isOpen ? 'humi' : null)}
            />
            <ReactivateTenantDialog {...dialog('reactivate')} />
            {RESTRICTIONS.map(({ restriction }) => (
                <RestrictTenantDialog
                    key={restriction}
                    restriction={restriction}
                    {...dialog(restriction)}
                />
            ))}
        </>
    );
}
