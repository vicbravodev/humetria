import FormDialog from '@/components/humetria/form-dialog';
import OptionCardGroup from '@/components/humetria/option-card-group';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { copy } from '@/routes/tenant/campaigns/program/actions';
import type { ProgramAction, ProgramRow } from '@/types';

/**
 * An action is repeated in other rows as independent copies (planned, with no history): each is followed and reported by
 * itself, and none is linked to several rows.
 */
export default function CopyDialog({
    open,
    onOpenChange,
    campaignId,
    action,
    rows,
}: {
    open: boolean;
    onOpenChange: (open: boolean) => void;
    campaignId: string;
    action: ProgramAction;
    rows: ProgramRow[];
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Copiar a otras filas"
            description={`${action.title}. Cada copia empieza planeada y sin avances.`}
            form={copy.form([tenantSlug, campaignId, action.id])}
            submit="Copiar"
        >
            {(errors) => (
                <OptionCardGroup
                    type="checkbox"
                    name="item_ids[]"
                    legend="Filas"
                    className="max-h-72 overflow-y-auto"
                    options={rows
                        .filter((row) => row.id !== action.itemId)
                        .map((row) => ({ value: row.id, label: row.label }))}
                    error={errors['item_ids']}
                />
            )}
        </FormDialog>
    );
}
