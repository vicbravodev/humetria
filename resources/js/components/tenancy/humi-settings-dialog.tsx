import FormDialog from '@/components/humetria/form-dialog';
import HumiSettingsFields from '@/components/tenancy/humi-settings-fields';
import { Skeleton } from '@/components/ui/skeleton';
import { useTenantAiSettings } from '@/hooks/use-tenant-ai-settings';
import { update } from '@/routes/companies/assistant';

/**
 * What the superadmin decides about Humi for a company: whether it is on, and its budget of tokens for the month (empty:
 * the platform's default). It shows what the company used this month, read when the dialog opens; Guardar waits for it.
 */
export default function HumiSettingsDialog({
    tenantId,
    tradeName,
    open,
    onOpenChange,
}: {
    tenantId: string;
    tradeName: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    const settings = useTenantAiSettings(tenantId, open);

    return (
        <FormDialog
            open={open}
            onOpenChange={onOpenChange}
            title={`Humi en ${tradeName}`}
            description="Enciende o apaga al asistente de IA de esta empresa y fija cuánto puede usar al mes."
            form={update.form(tenantId)}
            submit="Guardar"
            blocked={settings === null}
        >
            {(errors) =>
                settings === null ? (
                    <div
                        className="grid gap-3"
                        role="status"
                        aria-label="Cargando"
                    >
                        <Skeleton className="h-6 w-2/3" />
                        <Skeleton className="h-11 w-full" />
                    </div>
                ) : (
                    <HumiSettingsFields
                        settings={settings}
                        budgetError={errors['monthly_token_budget']}
                    />
                )
            }
        </FormDialog>
    );
}
