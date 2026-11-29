import TransferCompanyForm from '@/components/billing/transfer-company-form';
import FormSheet from '@/components/humetria/form-sheet';
import { store } from '@/routes/billing/transfers';
import type { AccountCompanyRow } from '@/types';

/**
 * Moves a company to another account, or to none, from a cut and with a reason, in the wide side panel with what it would
 * do beside the fields. It never gives or takes access from anyone.
 */
export default function TransferCompanyDialog({
    company,
    today,
    open,
    onOpenChange,
}: {
    company: AccountCompanyRow;
    today: string;
    open: boolean;
    onOpenChange: (open: boolean) => void;
}) {
    return (
        <FormSheet
            wide
            open={open}
            onOpenChange={onOpenChange}
            title={`Trasladar · ${company.trade_name}`}
            description="Los estados de cuenta ya hechos se quedan con la cuenta de antes; los siguientes van a la nueva. La empresa conserva su plan y su gente conserva su acceso."
            form={store.form(company.company_id)}
            submit="Trasladar empresa"
        >
            {(errors) => (
                <TransferCompanyForm
                    company={company}
                    today={today}
                    errors={errors}
                />
            )}
        </FormSheet>
    );
}
