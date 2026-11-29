import { useState } from 'react';
import SettingsEmailSheet from '@/components/recruitment/settings-email-sheet';
import { Button } from '@/components/ui/button';
import { TableCell, TableRow } from '@/components/ui/table';
import type { RecruitmentEmailTemplate } from '@/types';

/** One email: which it is, its subject and, for whoever configures, the panel to change its text. */
export default function SettingsEmailRow({
    email,
    canManage,
}: {
    email: RecruitmentEmailTemplate;
    canManage: boolean;
}) {
    const [editing, setEditing] = useState(false);

    return (
        <TableRow>
            <TableCell className="font-medium whitespace-normal max-md:w-full">
                {email.label}
            </TableCell>
            <TableCell className="whitespace-normal text-muted-foreground">
                {email.subject}
            </TableCell>
            <TableCell className="text-right">
                {canManage && (
                    <>
                        <Button
                            variant="ghost"
                            onClick={() => setEditing(true)}
                            aria-label={`Editar ${email.label}`}
                        >
                            Editar
                        </Button>
                        <SettingsEmailSheet
                            open={editing}
                            onOpenChange={setEditing}
                            email={email}
                        />
                    </>
                )}
            </TableCell>
        </TableRow>
    );
}
