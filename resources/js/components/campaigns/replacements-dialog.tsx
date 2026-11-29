import FormField from '@/components/form-field';
import FormDialog from '@/components/humetria/form-dialog';
import ReplacementGenderField from '@/components/campaigns/replacement-gender-field';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import { replacements } from '@/routes/tenant/campaigns';
import type { ReplacementPool } from '@/types';

/**
 * Draws more people into the sample when some of the drawn will not answer (III.2 c): of the same gender as them, so the
 * sample keeps its split (III.1).
 */
export default function ReplacementsDialog({
    campaignId,
    pool,
    open,
    onOpenChange,
}: {
    campaignId: string;
    pool: ReplacementPool[];
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title="Sortear reemplazos para la muestra"
            description="Se eligen al azar entre quienes no están en la muestra, del mismo género de quienes no contestarán, y reciben la Guía III por correo o por WhatsApp."
            form={replacements.form([tenantSlug, campaignId])}
            submit="Sortear e invitar"
        >
            {(errors) => (
                <>
                    <ReplacementGenderField
                        pool={pool}
                        error={errors['gender']}
                    />
                    <FormField
                        name="count"
                        label="¿Cuántas personas más?"
                        idPrefix="replacements"
                        type="number"
                        min={1}
                        inputMode="numeric"
                        defaultValue="1"
                        error={errors['count']}
                    />
                </>
            )}
        </FormDialog>
    );
}
