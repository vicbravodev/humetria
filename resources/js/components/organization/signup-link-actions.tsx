import { router } from '@inertiajs/react';
import {
    CirclePause,
    Copy,
    Inbox,
    Play,
    QrCode,
    RefreshCw,
    X,
} from 'lucide-react';
import { useState } from 'react';
import { toast } from 'sonner';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { copyLink } from '@/lib/recruitment/share';
import {
    close,
    pause,
    poster,
    renew,
    resume,
} from '@/routes/tenant/employees/signup-links';
import { index as signupRequests } from '@/routes/tenant/employees/signup-requests';
import type { SignupLinkRow } from '@/types';

/** The address onto the clipboard, and a toast says how it went. */
async function copyAddress(url: string): Promise<void> {
    if ((await copyLink(navigator, url)) === 'copied') {
        toast.success('Enlace copiado');
    } else {
        toast.error('No pudimos copiar el enlace. Inténtalo de nuevo.');
    }
}

/**
 * What a live link can do from the list: an open one shows its poster, is copied or paused; a paused one is resumed or
 * shows its poster; an expired one is renewed;
 * any of them is closed for good, after a question.
 */
export default function SignupLinkActions({
    days,
    link,
}: {
    days: number;
    link: SignupLinkRow;
}) {
    const tenantSlug = useTenantSlug();
    const [closing, setClosing] = useState(false);
    const ids = { tenant: tenantSlug, link: link.id };
    const post = (url: string) =>
        router.post(url, {}, { preserveScroll: true });
    const expired = link.status === 'expired';
    const showPoster: RowMenuItem = {
        label: 'Ver cartel con QR',
        icon: QrCode,
        href: poster(ids),
    };
    const items: RowMenuItem[] = [
        ...(expired
            ? [
                  {
                      label: `Renovar por ${days} días`,
                      icon: RefreshCw,
                      onSelect: () => post(renew.url(ids)),
                  },
              ]
            : link.paused
              ? [
                    {
                        label: 'Reanudar',
                        icon: Play,
                        onSelect: () => post(resume.url(ids)),
                    },
                    showPoster,
                ]
              : [
                    showPoster,
                    {
                        label: 'Copiar enlace',
                        icon: Copy,
                        onSelect: () => void copyAddress(link.url),
                    },
                    {
                        label: 'Pausar',
                        icon: CirclePause,
                        onSelect: () => post(pause.url(ids)),
                    },
                ]),
        ...(link.pending + link.approved > 0
            ? [
                  {
                      label: 'Ver solicitudes',
                      icon: Inbox,
                      href: signupRequests(tenantSlug, {
                          query: { link: link.id },
                      }),
                  },
              ]
            : []),
        {
            label: 'Cerrar enlace',
            icon: X,
            destructive: true,
            onSelect: () => setClosing(true),
        },
    ];

    return (
        <>
            <RowMenu
                label={`Acciones del enlace de ${link.work_center}`}
                test="signup-link-actions"
                items={items}
            />
            <ConfirmDialog
                open={closing}
                onOpenChange={setClosing}
                title={`¿Cerrar el enlace de ${link.work_center}?`}
                description="Deja de recibir registros y no se puede volver a abrir. Las solicitudes que ya llegaron se quedan para que las revises."
                confirmLabel="Sí, cerrar"
                dismissLabel="Volver"
                form={close.form(ids)}
                preserveScroll
            />
        </>
    );
}
