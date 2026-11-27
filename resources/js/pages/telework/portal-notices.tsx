import { Head } from '@inertiajs/react';
import { Home, HeartPulse, TriangleAlert } from 'lucide-react';
import IconTile from '@/components/humetria/icon-tile';
import PortalNoticeDialog from '@/components/telework/portal/portal-notice-dialog';
import PortalNoticesList from '@/components/telework/portal/portal-notices-list';
import WorkerFrame from '@/components/worker-access/worker-frame';
import { NOTICE_KINDS } from '@/lib/telework/notices';
import { show } from '@/routes/portal/telework';
import type { NoticeKindValue, Paginated, PortalNotice } from '@/types';

const ICONS = {
    condition_change: TriangleAlert,
    address_change: Home,
    work_risk: HeartPulse,
} satisfies Record<NoticeKindValue, typeof Home>;

export default function PortalNotices({
    slug,
    company,
    name,
    today,
    states,
    notices,
}: {
    slug: string;
    company: string;
    name: string;
    today: string;
    states: Record<string, string>;
    notices: Paginated<PortalNotice>;
}) {
    return (
        <WorkerFrame company={company} back={show.url(slug)}>
            <Head title="Sus avisos" />
            <div className="flex w-full flex-col gap-6">
                <div className="flex flex-col gap-2">
                    <h1 className="text-title-portal">
                        Sus avisos por escrito
                    </h1>
                    <p className="text-muted-foreground">
                        Aquí avisa a su empresa y a la Comisión de Seguridad e
                        Higiene. Cada aviso lleva la fecha en que lo escribe, la
                        fecha en que ocurrió y su descripción.
                    </p>
                </div>
                <ul className="grid gap-3">
                    {NOTICE_KINDS.map((kind) => {
                        const Icon = ICONS[kind.value];

                        return (
                            <li
                                key={kind.value}
                                className="flex items-start gap-3.5 card p-4"
                            >
                                <IconTile icon={Icon} />
                                <div className="flex min-w-0 flex-1 flex-col gap-1">
                                    <p className="text-base font-semibold">
                                        {kind.title}
                                    </p>
                                    <p className="text-base text-muted-foreground">
                                        {kind.help}
                                    </p>
                                    <div className="mt-2">
                                        <PortalNoticeDialog
                                            slug={slug}
                                            kind={kind.value}
                                            title={kind.title}
                                            name={name}
                                            today={today}
                                            states={states}
                                        />
                                    </div>
                                </div>
                            </li>
                        );
                    })}
                </ul>
                <PortalNoticesList notices={notices} />
            </div>
        </WorkerFrame>
    );
}
