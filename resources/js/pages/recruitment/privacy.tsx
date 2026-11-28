import { Head, setLayoutProps } from '@inertiajs/react';
import { useState } from 'react';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import PrivacyAnswerDialog from '@/components/recruitment/privacy-answer-dialog';
import PrivacyBlocked from '@/components/recruitment/privacy-blocked';
import PrivacyDeliveryDialog from '@/components/recruitment/privacy-delivery-dialog';
import PrivacyExportDialog from '@/components/recruitment/privacy-export-dialog';
import PrivacyRequests from '@/components/recruitment/privacy-requests';
import PrivacyToolbar from '@/components/recruitment/privacy-toolbar';
import { Badge } from '@/components/ui/badge';
import { Button } from '@/components/ui/button';
import { urgentNotice } from '@/lib/recruitment/privacy';
import { recruitmentTrail } from '@/lib/recruitment/trail';
import type {
    BlockedDay,
    DataRequestRow,
    Paginated,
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
}) {
    const { tab, counts, requests, today } = props;
    const [answering, setAnswering] = useState<DataRequestRow | null>(null);
    const [delivering, setDelivering] = useState<DataRequestRow | null>(null);
    const first = tab === 'open' ? requests.data[0] : undefined;
    const notice = urgentNotice(first, today);
    const open =
        counts.open === 1
            ? '1 solicitud abierta'
            : `${counts.open} solicitudes abiertas`;

    setLayoutProps({ breadcrumbs: recruitmentTrail('Privacidad') });

    return (
        <>
            <Head title="Privacidad de candidatos" />
            <div className="flex w-full flex-col gap-6 px-4 py-6 md:gap-8 md:px-10 md:pt-8 md:pb-16">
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
                {notice !== null && first !== undefined && (
                    <Notice
                        action={
                            <Button
                                variant="outline"
                                size="sm"
                                onClick={() => setAnswering(first)}
                            >
                                Atender ahora
                            </Button>
                        }
                    >
                        <strong>{notice}</strong> Exporta sus datos (CV,
                        respuestas, notas, evaluaciones y la de la IA) y
                        mándaselos desde su solicitud.
                    </Notice>
                )}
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
                        onAnswer={setAnswering}
                        onDeliver={setDelivering}
                    />
                )}
                <Pagination page={requests} label="Páginas de solicitudes" />
            </div>
            {answering !== null && (
                <PrivacyAnswerDialog
                    request={answering}
                    onClose={() => setAnswering(null)}
                />
            )}
            {delivering !== null && (
                <PrivacyDeliveryDialog
                    request={delivering}
                    today={today}
                    onClose={() => setDelivering(null)}
                />
            )}
        </>
    );
}
