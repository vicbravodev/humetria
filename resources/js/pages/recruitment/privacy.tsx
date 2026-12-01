import { Head, setLayoutProps } from '@inertiajs/react';
import { useState } from 'react';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import PrivacyActionDialog from '@/components/recruitment/privacy-action-dialog';
import PrivacyBlocked from '@/components/recruitment/privacy-blocked';
import PrivacyExportDialog from '@/components/recruitment/privacy-export-dialog';
import PrivacyRequests from '@/components/recruitment/privacy-requests';
import PrivacyToolbar from '@/components/recruitment/privacy-toolbar';
import PrivacyUrgentNotice from '@/components/recruitment/privacy-urgent-notice';
import { Badge } from '@/components/ui/badge';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import type {
    BlockedDay,
    DataRequestRow,
    Paginated,
    PrivacyAction,
    PrivacyTab,
} from '@/types';

/**
 * «Privacidad de candidatos» (board Privacidad, base: the complaints inbox): the ARCO requests with the 20 days the law
 * gives, the first due on top; answering one emails the person; the blocked, only as how many and when they are erased.
 */
export default function RecruitmentPrivacy(props: {
    tab: PrivacyTab;
    counts: Record<PrivacyTab, number>;
    filters: { q: string };
    requests: Paginated<DataRequestRow>;
    blocked: BlockedDay[];
    today: string;
    dataRequestDays: number;
    blockDays: number;
}) {
    const { tab, counts, requests, today } = props;
    const [acting, setActing] = useState<{
        request: DataRequestRow;
        action: PrivacyAction;
    } | null>(null);
    const act = (request: DataRequestRow, action: PrivacyAction) =>
        setActing({ request, action });
    const first = tab === 'open' ? requests.data[0] : undefined;
    const open =
        counts.open === 1
            ? '1 solicitud abierta'
            : `${counts.open} solicitudes abiertas`;

    setLayoutProps({ breadcrumbs: recruitmentTrail('Privacidad') });

    return (
        <>
            <Head title="Privacidad de candidatos" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    title="Privacidad de candidatos"
                    status={
                        counts.open > 0 ? (
                            <Badge variant="warning">{open}</Badge>
                        ) : undefined
                    }
                    description={`Las solicitudes de acceso, rectificación, cancelación y oposición de quienes se postularon. La ley da ${props.dataRequestDays} días para responder.`}
                >
                    <PrivacyExportDialog />
                </PageHeader>
                <PrivacyUrgentNotice
                    request={first}
                    today={today}
                    onAnswer={(request) => act(request, 'answer')}
                    onDeliver={(request) => act(request, 'deliver')}
                />
                <PrivacyToolbar
                    filters={{ ...props.filters, tab }}
                    counts={counts}
                />
                {tab === 'blocked' ? (
                    <PrivacyBlocked
                        total={counts.blocked}
                        days={props.blocked}
                    />
                ) : (
                    <PrivacyRequests
                        requests={requests.data}
                        answered={tab === 'answered'}
                        searching={props.filters.q !== ''}
                        today={today}
                        onAct={act}
                    />
                )}
                <Pagination page={requests} label="Páginas de solicitudes" />
            </div>
            {acting !== null && (
                <PrivacyActionDialog
                    acting={acting}
                    today={today}
                    blockDays={props.blockDays}
                    onClose={() => setActing(null)}
                />
            )}
        </>
    );
}
