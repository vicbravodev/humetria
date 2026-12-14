import { Head } from '@inertiajs/react';
import { useState } from 'react';
import PortalAskAdvance from '@/components/expenses/portal-ask-advance';
import PortalAttention from '@/components/expenses/portal-attention';
import PortalPending from '@/components/expenses/portal-pending';
import PortalRequests from '@/components/expenses/portal-requests';
import PortalSendReimbursement from '@/components/expenses/portal-send-reimbursement';
import PortalTeamLink from '@/components/expenses/portal-team-link';
import { Button } from '@/components/ui/button';
import WorkerFrame from '@/components/worker-frame';
import { markedCents, sendable } from '@/lib/expenses/pending';
import { pesosText } from '@/lib/expenses/pesos';
import { home } from '@/routes/worker';
import type {
    PortalNoInvoice,
    PortalPolicy,
    ExpenseOption,
    Paginated,
    PortalExpenseAttention,
    PortalExpenseRequest,
    PortalOpenAdvance,
    PortalPendingExpense,
} from '@/types';

/**
 * «Mis gastos» in the person's portal, in usted (lienzo GV2Portal): what they keep to ask for later («Por enviar») and
 * «Agregar gasto», what they have asked for, and «Pedir anticipo» at the end; «Pedir reembolso de $X» stuck to the foot
 * while something has its receipt. Where their center has Gastos off, all of it is only shown (P6).
 */
export default function ExpensesPortal({
    slug,
    company,
    canAsk,
    today,
    teamPending,
    attention,
    requests,
    categories,
    caps,
    noInvoice,
    projects,
    pending,
    maxLines,
    openAdvances,
}: {
    slug: string;
    company: string;
    /** Whether their center has Gastos on, so they can keep, change or ask for something. */
    canAsk: boolean;
    /** Today as the company lives it, Y-m-d. */
    today: string;
    /** How many requests of their team wait for their answer. */
    teamPending: number;
    /** What waits on the person, the most urgent first, five at most. */
    attention: PortalExpenseAttention[];
    requests: Paginated<PortalExpenseRequest>;
    /** The categories in use of the company. */
    categories: ExpenseOption[];
    /** The caps of the person's policy, to ask why past one (C-17). */
    caps: PortalPolicy['caps'];
    noInvoice: PortalNoInvoice | null;
    /** The projects and clients in use of the company. */
    projects: ExpenseOption[];
    /** What they keep to ask for later, the newest first. */
    pending: PortalPendingExpense[];
    /** How many expenses one reimbursement takes. */
    maxLines: number;
    /** Their advances whose money was given, where an expense kept may go. */
    openAdvances: PortalOpenAdvance[];
}) {
    const [openId, setOpenId] = useState<string | null>(null);
    const [sending, setSending] = useState(false);
    const askable = markedCents(pending, sendable(pending, maxLines));
    const policy = { caps, noInvoice };

    return (
        <WorkerFrame
            company={company}
            back={home.url(slug)}
            actions={
                canAsk && askable > 0 ? (
                    <Button
                        className="h-14 w-full text-lg font-semibold"
                        onClick={() => setSending(true)}
                    >
                        Pedir reembolso de{' '}
                        {pesosText((askable / 100).toFixed(2))}
                    </Button>
                ) : undefined
            }
        >
            <Head title="Mis gastos" />
            <h1 className="text-title-portal">Mis gastos</h1>
            <p className="mt-2 text-muted-foreground">
                {canAsk
                    ? 'Cada gasto se guarda al agregarlo, aquí y en la app. Pida el reembolso cuando quiera.'
                    : 'Gastos está apagado en su centro. Sus gastos se guardan sin cambios hasta que lo vuelvan a prender. Puede terminar lo que ya solicitó.'}
            </p>
            <PortalTeamLink slug={slug} pending={teamPending} />
            <PortalAttention slug={slug} today={today} items={attention} />
            <PortalPending
                context={{
                    slug,
                    canAsk,
                    today,
                    categories,
                    policy,
                    advances: openAdvances,
                }}
                pending={pending}
                open={{ id: openId, onOpen: setOpenId }}
            />
            <PortalRequests slug={slug} requests={requests} />
            {canAsk && (
                <>
                    <PortalAskAdvance
                        form={{ slug, today, categories, policy, projects }}
                        sent={requests.total}
                    />
                    <PortalSendReimbursement
                        context={{ slug, pending, maxLines, caps, projects }}
                        open={sending}
                        onOpenChange={setSending}
                        onAddReceipt={setOpenId}
                    />
                </>
            )}
        </WorkerFrame>
    );
}
