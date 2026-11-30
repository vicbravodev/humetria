import { withMxnCode } from '@/lib/mxn';
import type { AccountCompanyRow } from '@/types';

/** Under a company the account pays: what it pays a month before VAT (unless it needs a quotation), who paid it before and the plan change that is coming. */
export default function AccountCompanyDetails({
    company,
}: {
    company: AccountCompanyRow;
}) {
    const { subscription } = company;

    return (
        <>
            {subscription !== null &&
                !subscription.quote.requires_quotation && (
                    <p className="font-medium tabular-nums">
                        {withMxnCode(subscription.quote.subtotal)}
                    </p>
                )}
            {company.previous_payer !== null && (
                <p className="text-caption text-muted-foreground">
                    Antes la pagaba {company.previous_payer}
                </p>
            )}
            {subscription?.scheduled != null && (
                <p
                    data-test="plan-scheduled"
                    className="text-caption text-muted-foreground"
                >
                    El {subscription.scheduled.effective_on}:{' '}
                    {subscription.scheduled.summary}
                </p>
            )}
        </>
    );
}
