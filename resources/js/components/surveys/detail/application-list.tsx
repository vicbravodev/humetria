import { Link } from '@inertiajs/react';
import CountTabs from '@/components/humetria/count-tabs';
import Pagination from '@/components/humetria/pagination';
import { Badge } from '@/components/ui/badge';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import {
    answersLine,
    applicationState,
    entryLabel,
} from '@/lib/surveys/detail-text';
import { show } from '@/routes/tenant/surveys';
import { show as showApplication } from '@/routes/tenant/surveys/applications';
import type {
    Paginated,
    SurveyApplicationRow,
    SurveyApplicationTab,
} from '@/types';

const TABS: { tab: SurveyApplicationTab; label: string }[] = [
    { tab: 'open', label: 'Abiertas' },
    { tab: 'scheduled', label: 'Programadas' },
    { tab: 'closed', label: 'Cerradas' },
    { tab: 'all', label: 'Todas' },
];

/** «Aplicaciones»: each time the survey was applied, by state, with how many answered. */
export default function ApplicationList({
    surveyId,
    applications,
    tabs,
    status,
}: {
    surveyId: string;
    applications: Paginated<SurveyApplicationRow>;
    tabs: Record<SurveyApplicationTab, number>;
    status: SurveyApplicationTab;
}) {
    const tenantSlug = useTenantSlug();

    return (
        <section
            className="flex min-w-0 flex-col gap-4"
            aria-labelledby="aplicaciones"
        >
            <div className="flex flex-wrap items-center justify-between gap-3">
                <h2 id="aplicaciones" className="text-lg font-semibold">
                    Aplicaciones
                </h2>
                <CountTabs
                    label="Estado de las aplicaciones"
                    tabs={TABS.map(({ tab, label }) => ({
                        label,
                        count: tabs[tab],
                        href: show.url(
                            [tenantSlug, surveyId],
                            tab === 'all' ? {} : { query: { status: tab } },
                        ),
                        active: status === tab,
                    }))}
                />
            </div>
            {applications.data.length === 0 ? (
                <p className="card px-6 py-8 text-center text-muted-foreground">
                    {tabs.all === 0
                        ? 'Aún no la aplicas. Cada aplicación tiene sus fechas, su entrada y sus campos.'
                        : 'No hay aplicaciones en este estado.'}
                </p>
            ) : (
                <ul
                    aria-label="Aplicaciones"
                    className="divide-y overflow-hidden card"
                >
                    {applications.data.map((application) => {
                        const state = applicationState(application.status);
                        const answers = answersLine(application);

                        return (
                            <li
                                key={application.id}
                                className="flex flex-col gap-3 px-5 py-4 sm:flex-row sm:items-center sm:gap-6"
                            >
                                <div className="flex min-w-0 flex-1 flex-col gap-1">
                                    <div className="flex flex-wrap items-center gap-2">
                                        <Link
                                            href={showApplication.url([
                                                tenantSlug,
                                                surveyId,
                                                application.id,
                                            ])}
                                            className="touch-hit font-medium text-foreground hover:text-primary"
                                        >
                                            {application.name}
                                        </Link>
                                        <Badge variant={state.variant}>
                                            {state.label}
                                        </Badge>
                                    </div>
                                    <p className="text-sm text-muted-foreground">
                                        {entryLabel(application.entry)} ·{' '}
                                        {application.dates}
                                    </p>
                                    {application.fields !== '' && (
                                        <p className="text-sm text-muted-foreground">
                                            {application.fields}
                                        </p>
                                    )}
                                </div>
                                <div className="flex items-baseline gap-2 sm:flex-col sm:items-end sm:gap-0">
                                    <span className="text-2xl font-semibold tabular-nums">
                                        {answers.value}
                                    </span>
                                    <span className="text-sm text-muted-foreground">
                                        {answers.label}
                                    </span>
                                </div>
                            </li>
                        );
                    })}
                </ul>
            )}
            <Pagination page={applications} label="Páginas de aplicaciones" />
        </section>
    );
}
