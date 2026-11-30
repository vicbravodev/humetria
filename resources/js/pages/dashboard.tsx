import { Head, usePage } from '@inertiajs/react';
import PageHeader from '@/components/humetria/page-header';
import DashboardNextStep from '@/components/tenancy/dashboard-next-step';
import DashboardNoCenters from '@/components/tenancy/dashboard-no-centers';
import DashboardRoutes from '@/components/tenancy/dashboard-routes';
import DashboardUrgencies from '@/components/tenancy/dashboard-urgencies';
import DashboardWeek from '@/components/tenancy/dashboard-week';
import { greeting, panelSummary } from '@/lib/dashboard';
import { index as pendingIndex } from '@/routes/tenant/pending';
import type {
    CenterRoutes,
    DashboardSummary,
    Paginated,
    Urgency,
    WeekItem,
} from '@/types';
import { usePendingCount } from '@/hooks/use-pending-count';

type Props = {
    /** "Viernes 30 de octubre", in Mexico City. */
    today: string;
    hasWorkCenters: boolean;
    /** The standards the person may see, of those the company has. */
    norms: string[];
    summary: DashboardSummary;
    urgencies: Urgency[];
    week: WeekItem[];
    centers: Paginated<CenterRoutes>;
};

/**
 * The company's panel (rediseño v2, board V2-Panel): what to attend first and where each route goes, with the next step
 * and the week at the side; the side drops below the content under 1240 px.
 */
export default function Dashboard(props: Props) {
    const { auth, tenant } = usePage().props;
    const pending = usePendingCount();

    return (
        <>
            <Head title="Panel" />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption={props.today}
                    title={greeting(auth.user.name)}
                    description={panelSummary(props.summary)}
                />
                {props.hasWorkCenters ? (
                    <div className="grid items-start gap-8 wide:grid-cols-[minmax(0,1fr)_340px]">
                        <div className="flex min-w-0 flex-col gap-8">
                            <DashboardUrgencies
                                items={props.urgencies}
                                more={
                                    pending === null || tenant === null
                                        ? undefined
                                        : pendingIndex(tenant.slug)
                                }
                            />
                            <DashboardRoutes
                                centers={props.centers}
                                norms={props.norms}
                            />
                        </div>
                        <aside className="flex flex-col gap-4">
                            <DashboardNextStep
                                centers={props.centers.data}
                                norms={props.norms}
                                setsUp={
                                    tenant?.can.manage_telework === true &&
                                    tenant.can.manage_seating
                                }
                            />
                            <DashboardWeek items={props.week} />
                        </aside>
                    </div>
                ) : (
                    <DashboardNoCenters />
                )}
            </div>
        </>
    );
}
