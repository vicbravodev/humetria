import TransferFields from '@/components/billing/transfer-fields';
import TransferPreviewPanel from '@/components/billing/transfer-preview-panel';
import { useLivePreview } from '@/hooks/use-live-preview';
import { nextCut, parseTransferPreview } from '@/lib/billing-transfer';
import { preview } from '@/routes/billing/transfers';
import type { AccountCompanyRow } from '@/types';

/** The fields of the move of a company, with what it would do beside them, asked again as they change: nobody confirms what they have not seen. */
export default function TransferCompanyForm({
    company,
    today,
    errors,
}: {
    company: AccountCompanyRow;
    today: string;
    errors: Partial<Record<string, string>>;
}) {
    const {
        anchorRef,
        result,
        errors: refused,
        schedule,
    } = useLivePreview(
        preview.url(company.company_id),
        parseTransferPreview,
        false,
    );

    return (
        <div
            ref={anchorRef}
            onChange={schedule}
            onClick={schedule}
            onKeyUp={schedule}
            className="grid items-start gap-6 lg:grid-cols-[minmax(0,1fr)_300px]"
        >
            <TransferFields
                effectiveOn={nextCut(today)}
                errors={{ ...refused, ...errors }}
            />
            <TransferPreviewPanel preview={result} />
        </div>
    );
}
