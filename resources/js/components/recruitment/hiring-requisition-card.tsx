import { Form } from '@inertiajs/react';
import { useState } from 'react';
import HiringRequisitionSheet from '@/components/recruitment/hiring-requisition-sheet';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { requisitionLine, requisitionTag } from '@/lib/recruitment/hiring';
import { withdraw } from '@/routes/portal/hiring/requisitions';
import type { HiringRequisitionRow } from '@/types';

/**
 * One requisition the boss asked for: the job and how many, when it was asked or answered, where it stands and what RH
 * wrote. One sent back can be changed and sent again; one that waits can be taken back.
 */
export default function HiringRequisitionCard({
    slug,
    requisition,
}: {
    slug: string;
    requisition: HiringRequisitionRow;
}) {
    const [editing, setEditing] = useState(false);
    const tag = requisitionTag(requisition.status);
    const open =
        requisition.status === 'pending' ||
        requisition.status === 'changes_requested';

    return (
        <li className="flex flex-col gap-1.5 card p-4">
            <span className="font-semibold">
                {requisition.title} ·{' '}
                {requisition.openings === 1
                    ? '1 plaza'
                    : `${requisition.openings} plazas`}
            </span>
            <span className="text-muted-foreground">
                {requisitionLine(requisition)}
            </span>
            <Badge variant={tag.variant} className="self-start">
                {tag.label}
            </Badge>
            {requisition.note !== null && (
                <p className="mt-1 rounded-lg bg-accent px-3 py-2">
                    <span className="font-medium">Recursos Humanos: </span>
                    {requisition.note}
                </p>
            )}
            {open && (
                <div className="mt-2 flex flex-wrap gap-2">
                    {requisition.form !== null && (
                        <Button onClick={() => setEditing(true)}>
                            Cambiar y mandar de nuevo
                        </Button>
                    )}
                    <Form
                        {...withdraw.form({
                            tenant: slug,
                            requisition: requisition.id,
                        })}
                        options={{ preserveScroll: true }}
                    >
                        <Button type="submit" variant="outline">
                            Retirar
                        </Button>
                    </Form>
                </div>
            )}
            {requisition.form !== null && (
                <HiringRequisitionSheet
                    slug={slug}
                    requisition={{ id: requisition.id, form: requisition.form }}
                    open={editing}
                    onOpenChange={setEditing}
                />
            )}
        </li>
    );
}
