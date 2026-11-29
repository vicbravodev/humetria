import { FileText, Plus } from 'lucide-react';
import { useState } from 'react';
import RowMenu from '@/components/humetria/row-menu';
import ActionSheet from '@/components/interventions/action-sheet';
import AnalysisDialog from '@/components/interventions/analysis-dialog';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { store } from '@/routes/tenant/campaigns/program/actions';
import type { ProgramRow, ProgramTools } from '@/types';

type Opened = 'action' | 'analysis' | null;

/** What HR does on a row: add an action to it, or write its analysis (the menu opens a side panel or a dialog). */
export default function ProgramRowMenu({
    row,
    campaignId,
    tools,
}: {
    row: ProgramRow;
    campaignId: string;
    tools: ProgramTools;
}) {
    const tenantSlug = useTenantSlug();
    const [opened, setOpened] = useState<Opened>(null);
    const close = (open: boolean) => {
        if (!open) {
            setOpened(null);
        }
    };

    return (
        <>
            <RowMenu
                label={`Acciones de ${row.label}`}
                items={[
                    {
                        label: 'Agregar acción',
                        icon: Plus,
                        onSelect: () => setOpened('action'),
                    },
                    {
                        label: 'Escribir el análisis',
                        icon: FileText,
                        onSelect: () => setOpened('analysis'),
                    },
                ]}
            />
            {opened === 'action' && (
                <ActionSheet
                    open
                    onOpenChange={close}
                    form={store.form([tenantSlug, campaignId, row.id])}
                    itemId={row.id}
                    itemLabel={row.label}
                    action={null}
                    tools={tools}
                />
            )}
            {opened === 'analysis' && (
                <AnalysisDialog
                    open
                    onOpenChange={close}
                    campaignId={campaignId}
                    row={row}
                />
            )}
        </>
    );
}
