import { Head, Link, setLayoutProps } from '@inertiajs/react';
import { Hourglass, Users } from 'lucide-react';
import ResultsNav from '@/components/engagement/results/results-nav';
import ManagerTable from '@/components/engagement/results/manager-table';
import SurveyProgressButton from '@/components/engagement/survey-progress-button';
import EmptyState from '@/components/humetria/empty-state';
import { Button } from '@/components/ui/button';
import Notice from '@/components/humetria/notice';
import PageHeader from '@/components/humetria/page-header';
import Pagination from '@/components/humetria/pagination';
import { useTenantSlug } from '@/hooks/use-tenant-slug';
import type { ManagerResults, ManagerRow, Paginated } from '@/types';
import { resultsCaption } from '@/lib/engagement/panel';
import { hidesSmallGroups } from '@/lib/group-minimum';
import {
    useEngagementKind,
    useEngagementRoutes,
    useEngagementTrail,
    useSurveyCrumb,
} from '@/hooks/use-engagement-routes';

/** The managers whose group of people is shown, by name (pantallas: Empleados, Eval-Cerrada). Never a ranking. */
export default function Managers({
    survey,
    available,
    minGroup,
    managers,
    hasHidden,
}: ManagerResults & { managers: Paginated<ManagerRow> }) {
    const tenantSlug = useTenantSlug();
    const routes = useEngagementRoutes();
    setLayoutProps({
        breadcrumbs: useEngagementTrail(useSurveyCrumb(survey), {
            title: 'Por jefe',
        }),
    });

    return (
        <>
            <Head title={`Por jefe · ${survey.name}`} />
            <div className="flex w-full flex-col gap-8 px-4 py-6 md:px-10 md:py-8">
                <PageHeader
                    caption={resultsCaption(useEngagementKind())}
                    title="Retroalimentación por jefe"
                    description="Cada jefe ve solo lo que contestó su grupo, sin las respuestas de nadie. Aquí no hay ranking: la lista va por nombre."
                />
                {available && (
                    <ResultsNav surveyId={survey.id} active="managers" />
                )}
                {hasHidden && (
                    <Notice>
                        <strong>Algunos jefes no aparecen.</strong> Su grupo
                        tuvo menos respuestas que el mínimo, o mostrarlo
                        permitiría deducir quién contestó.
                    </Notice>
                )}
                {!available ? (
                    <EmptyState
                        icon={Hourglass}
                        title="La retroalimentación estará disponible al cerrar la encuesta"
                        action={<SurveyProgressButton surveyId={survey.id} />}
                    >
                        Mientras sigue abierta, cada respuesta nueva diría qué
                        contestó quien acaba de contestar.
                    </EmptyState>
                ) : managers.data.length === 0 ? (
                    <EmptyState
                        icon={Users}
                        title="Ningún jefe tiene un grupo que se pueda mostrar"
                        action={
                            <Button asChild variant="outline">
                                <Link
                                    href={routes.results.url([
                                        tenantSlug,
                                        survey.id,
                                    ])}
                                >
                                    Ver resultados
                                </Link>
                            </Button>
                        }
                    >
                        {hidesSmallGroups(minGroup)
                            ? `Un grupo se muestra con al menos ${minGroup} respuestas.`
                            : 'Ningún grupo recibió respuestas.'}{' '}
                        Los resultados de toda la empresa siguen en la pantalla
                        de resultados.
                    </EmptyState>
                ) : (
                    <>
                        <ManagerTable
                            tenantSlug={tenantSlug}
                            surveyId={survey.id}
                            managers={managers.data}
                        />
                        <Pagination page={managers} label="Jefes" />
                    </>
                )}
            </div>
        </>
    );
}
