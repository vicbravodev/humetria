import { usePage } from '@inertiajs/react';
import ConfirmDialog from '@/components/humetria/confirm-dialog';
import { Button } from '@/components/ui/button';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { inviteAction } from '@/lib/worker-access/access';
import { invite } from '@/routes/tenant/worker-access';
import type { AccessPerson, WorkerAccessPageProps } from '@/types';

/**
 * Invites a person to create their key: to their email or WhatsApp, which RH never sees; for a person nothing reaches, RH gets
 * the link once to hand over. A new invitation ends the one sent before.
 */
export default function InviteButton({ person }: { person: AccessPerson }) {
    const tenantSlug = useTenantSlug();
    const { linkHours } = usePage<WorkerAccessPageProps>().props;
    const action = inviteAction(person, linkHours);

    return (
        <ConfirmDialog
            trigger={
                <Button variant="outline" size="sm">
                    {action.label}
                </Button>
            }
            title={action.title}
            description={action.description}
            confirmLabel={action.confirm}
            form={invite.form(tenantSlug)}
            transform={() => ({ employee_id: person.id })}
            preserveScroll
            destructive={false}
        />
    );
}
