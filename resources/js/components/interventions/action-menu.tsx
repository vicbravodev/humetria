import { Copy, History, Pencil, Plus, Trash2 } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import ActionDialogs from '@/components/interventions/action-dialogs';
import { isOpen } from '@/lib/action-form';
import type {
    ActionTool,
    ProgramAction,
    ProgramRow,
    ProgramTools,
} from '@/types';

/**
 * What is done to an action: record a step, edit it, copy it to other rows, cancel it (with a reason) or read its history.
 * Whoever only reads the Programa gets just the history. Nothing is deleted.
 */
export default function ActionMenu({
    action,
    campaignId,
    rows,
    tools,
}: {
    action: ProgramAction;
    campaignId: string;
    rows: ProgramRow[];
    tools: ProgramTools | null;
}) {
    const [opened, setOpened] = useState<ActionTool | null>(null);
    const writable = tools !== null && isOpen(action.status.value);

    return (
        <>
            <RowMenu
                label={`Opciones de ${action.title}`}
                items={[
                    ...(writable
                        ? [
                              {
                                  label: 'Registrar avance',
                                  icon: Plus,
                                  onSelect: () => setOpened('progress'),
                              },
                          ]
                        : []),
                    {
                        label: 'Ver historial',
                        icon: History,
                        onSelect: () => setOpened('history'),
                    },
                    ...(writable
                        ? [
                              {
                                  label: 'Editar',
                                  icon: Pencil,
                                  onSelect: () => setOpened('edit'),
                              },
                              {
                                  label: 'Copiar a otras filas',
                                  icon: Copy,
                                  onSelect: () => setOpened('copy'),
                              },
                              {
                                  label: 'Cancelar la acción',
                                  icon: Trash2,
                                  onSelect: () => setOpened('cancel'),
                                  destructive: true,
                              },
                          ]
                        : []),
                ]}
            />
            <ActionDialogs
                opened={opened}
                onClose={(open) => {
                    if (!open) {
                        setOpened(null);
                    }
                }}
                action={action}
                campaignId={campaignId}
                rows={rows}
                tools={tools}
            />
        </>
    );
}
