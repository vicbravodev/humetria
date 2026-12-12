import { useState } from 'react';
import PortalRequestSheet from '@/components/expenses/portal-request-sheet';
import GroupedList from '@/components/humetria/grouped-list';
import ListRow from '@/components/humetria/list-row';
import type { ExpenseOption, PortalPolicy } from '@/types';

/**
 * «Pedir anticipo» at the end of «Mis gastos» (lienzo GV2Portal, P9), apart from the reimbursement: it opens the form of an
 * advance in a sheet, which closes by itself once the request is sent (the number of requests changes).
 */
export default function PortalAskAdvance({
    form,
    sent,
}: {
    form: {
        slug: string;
        today: string;
        categories: ExpenseOption[];
        policy: PortalPolicy;
        projects: ExpenseOption[];
    };
    /** How many requests the person has: a sent one changes it. */
    sent: number;
}) {
    const [openedAt, setOpenedAt] = useState<number | null>(null);

    return (
        <>
            <GroupedList>
                <ListRow
                    title="Pedir anticipo"
                    meta="Dinero antes de gastar"
                    onSelect={() => setOpenedAt(sent)}
                />
            </GroupedList>
            <PortalRequestSheet
                {...form}
                open={openedAt === sent}
                onOpenChange={(open) => setOpenedAt(open ? sent : null)}
            />
        </>
    );
}
