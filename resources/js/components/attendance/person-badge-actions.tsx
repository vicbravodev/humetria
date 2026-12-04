import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { issue, pin, revoke } from '@/routes/tenant/attendance/people/badge';
import type { PersonBadge } from '@/types';

/**
 * What whoever manages the registro does with a person's badge (criterio 5.5), each asked first with what follows: issue it
 * when there is none; reissue it, clear its PIN (only once chosen) or revoke it when there is one. RH never sees the PIN.
 */
export default function PersonBadgeActions({
    person,
    badge,
}: {
    person: { id: string; name: string };
    badge: PersonBadge | null;
}) {
    const tenantSlug = useTenantSlug();
    const route = { tenant: tenantSlug, employee: person.id };

    if (badge === null) {
        return (
            <div>
                {/* Its own key: issued, the badge's dialogs take its place without inheriting its open state. */}
                <ConfirmDialog
                    key="issue"
                    trigger={<Button variant="outline">Emitir gafete</Button>}
                    title={`¿Emitir el gafete de ${person.name}?`}
                    description="El código se muestra una sola vez, para imprimirlo. Entrégalo en mano: la primera vez que lo use, elige su PIN en la tableta, y quien tenga el gafete antes podría elegirlo."
                    confirmLabel="Emitir gafete"
                    form={issue.form(route)}
                    preserveScroll
                    destructive={false}
                />
            </div>
        );
    }

    return (
        <div className="flex flex-wrap gap-2">
            <ConfirmDialog
                key="reissue"
                trigger={<Button variant="outline">Reponer gafete</Button>}
                title={`¿Reponer el gafete de ${person.name}?`}
                description="El gafete anterior deja de servir al instante, y con el nuevo elige otro PIN. El código se muestra una sola vez, para imprimirlo."
                confirmLabel="Reponer gafete"
                form={issue.form(route)}
                preserveScroll
            />
            {badge.pinChosen && (
                <ConfirmDialog
                    key="pin"
                    trigger={<Button variant="outline">Borrar su PIN</Button>}
                    title={`¿Borrar el PIN de ${person.name}?`}
                    description="Su gafete sigue sirviendo, y elige uno nuevo la próxima vez que use su gafete en la tableta. Hasta entonces, quien tenga el gafete podría elegirlo: confirma que está en sus manos."
                    confirmLabel="Borrar PIN"
                    form={pin.form(route)}
                    preserveScroll
                />
            )}
            <ConfirmDialog
                key="revoke"
                trigger={<Button variant="ghost">Revocar gafete</Button>}
                title={`¿Revocar el gafete de ${person.name}?`}
                description="Deja de servir al instante: ya no podrá marcar en la tableta del centro hasta que le emitas otro. Sus marcas se conservan."
                confirmLabel="Revocar gafete"
                form={revoke.form(route)}
                preserveScroll
            />
        </div>
    );
}
