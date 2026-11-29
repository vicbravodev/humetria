import { Landmark, ScrollText } from 'lucide-react';
import RowMenu from '@/components/humetria/row-menu';
import type { RowMenuItem } from '@/components/humetria/row-menu';
import { index as audit } from '@/routes/audit';
import { show as account } from '@/routes/billing/accounts';

/** «⋯» at the head of a company's page (RowMenu): its audit trail and the account that pays it, for whoever may read them. */
export default function CompanyMoreMenu({
    companyId,
    accountId,
    canAudit,
}: {
    companyId: string;
    accountId: string | null;
    canAudit: boolean;
}) {
    const items: RowMenuItem[] = [
        ...(canAudit
            ? [
                  {
                      label: 'Ver su bitácora',
                      icon: ScrollText,
                      href: audit.url({ query: { company: companyId } }),
                  },
              ]
            : []),
        ...(accountId === null
            ? []
            : [
                  {
                      label: 'Ver la cuenta que paga',
                      icon: Landmark,
                      href: account.url(accountId),
                  },
              ]),
    ];

    if (items.length === 0) {
        return null;
    }

    return <RowMenu label="Más acciones" items={items} header />;
}
